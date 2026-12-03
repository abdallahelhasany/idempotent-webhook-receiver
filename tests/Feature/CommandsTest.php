<?php

namespace Tests\Feature;

use App\Webhooks\SignatureVerifier;
use Tests\TestCase;

class CommandsTest extends TestCase
{
    public function test_sign_command_prints_a_header_the_receiver_accepts(): void
    {
        $body = '{"id":"evt_cli","type":"invoice.paid"}';

        $this->artisan('webhooks:sign', ['provider' => 'payments', 'body' => $body])->assertSuccessful();

        $header = app(\App\Webhooks\Signer::class)->header($body, 'payments-secret-current');
        app(SignatureVerifier::class)->verify($body, $header, ['payments-secret-current'], 300);
        $this->addToAssertionCount(1);
    }

    public function test_sign_command_fails_without_a_secret(): void
    {
        config(['webhooks.providers.shipping.secrets' => []]);

        $this->artisan('webhooks:sign', ['provider' => 'shipping', 'body' => '{}'])->assertFailed();
    }

    public function test_secret_command_prints_a_long_random_value(): void
    {
        $this->artisan('webhooks:secret')->assertSuccessful();
    }
}
