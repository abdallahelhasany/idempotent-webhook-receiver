<?php

namespace Tests;

use App\Webhooks\Signer;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Testing\TestResponse;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'webhooks.providers.payments.secrets' => ['payments-secret-current', 'payments-secret-previous'],
            'webhooks.providers.shipping.secrets' => ['shipping-secret'],
            'webhooks.providers.sandbox.secrets' => ['sandbox-secret'],
            'webhooks.tolerance' => 300,
            'webhooks.max_attempts' => 3,
            'webhooks.backoff' => ['base' => 30, 'cap' => 3600],
        ]);
    }

    /** @param array<string, mixed> $payload */
    protected function deliver(string $provider, array $payload, ?string $secret = null, ?int $timestamp = null): TestResponse
    {
        $body = json_encode($payload);
        $secret ??= config("webhooks.providers.{$provider}.secrets")[0];
        $signature = app(Signer::class)->header($body, $secret, $timestamp);

        return $this->deliverRaw($provider, $body, $signature);
    }

    protected function deliverRaw(string $provider, string $body, ?string $signature): TestResponse
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];

        if ($signature !== null) {
            $server['HTTP_X_WEBHOOK_SIGNATURE'] = $signature;
        }

        return $this->call('POST', "/api/webhooks/{$provider}", [], [], [], $server, $body);
    }

    /** @return array<string, mixed> */
    protected function paymentEvent(string $id = 'evt_1', string $type = 'invoice.paid', ?int $created = null, string $resource = 'in_1'): array
    {
        return [
            'id' => $id,
            'type' => $type,
            'created' => $created ?? now()->timestamp,
            'data' => ['object' => ['id' => $resource]],
        ];
    }

    /** @return array<string, mixed> */
    protected function sandboxEvent(string $id, int $failAttempts): array
    {
        return [
            'id' => $id,
            'type' => 'order.synced',
            'created' => now()->timestamp,
            'data' => ['fail_attempts' => $failAttempts, 'object' => ['id' => 'ord_'.$id]],
        ];
    }
}
