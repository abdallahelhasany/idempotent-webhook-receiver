<?php

namespace App\Actions;

use App\Enums\DeliveryOutcome;
use App\Enums\EventStatus;
use App\Jobs\ProcessWebhookEvent;
use App\Models\WebhookDelivery;
use App\Models\WebhookEvent;
use App\Webhooks\Exceptions\WebhookRejected;
use App\Webhooks\Provider;
use App\Webhooks\SignatureVerifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use JsonException;

class ReceiveWebhook
{
    public function __construct(private readonly SignatureVerifier $verifier)
    {
    }

    /**
     * @return array{status: string, event_id: string}
     *
     * @throws WebhookRejected
     */
    public function __invoke(Provider $provider, string $body, ?string $signature, ?string $ip): array
    {
        try {
            if (strlen($body) > (int) config('webhooks.max_body_bytes')) {
                throw WebhookRejected::badPayload('Payload too large.', 413);
            }

            $this->verifier->verify($body, $signature, $provider->secrets, (int) config('webhooks.tolerance'));

            $fields = $this->extract($provider, $body);
        } catch (WebhookRejected $rejected) {
            $this->recordDelivery($provider->name, null, $rejected->outcome, $rejected->getMessage(), $ip);

            throw $rejected;
        }

        $ulid = (string) Str::ulid();
        $now = now();

        $result = DB::transaction(function () use ($provider, $fields, $ulid, $now, $ip) {
            // INSERT OR IGNORE against the unique (provider, event_id) index: exactly one
            // concurrent delivery of the same event can win, the others see zero rows inserted.
            $inserted = DB::table('webhook_events')->insertOrIgnore([
                'id' => $ulid,
                'provider' => $provider->name,
                'event_id' => $fields['event_id'],
                'event_type' => $fields['event_type'],
                'resource_id' => $fields['resource_id'],
                'sequence' => $fields['sequence'],
                'payload' => json_encode($fields['payload'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                'status' => EventStatus::Received->value,
                'max_attempts' => (int) config('webhooks.max_attempts'),
                'received_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($inserted === 1) {
                $this->recordDelivery($provider->name, $ulid, DeliveryOutcome::Accepted, null, $ip);

                return ['status' => 'accepted', 'event_id' => $ulid, 'dispatch' => true];
            }

            $existing = WebhookEvent::query()
                ->where('provider', $provider->name)
                ->where('event_id', $fields['event_id'])
                ->firstOrFail();

            WebhookEvent::query()->whereKey($existing->id)->update([
                'duplicate_count' => DB::raw('duplicate_count + 1'),
            ]);

            $this->recordDelivery($provider->name, $existing->id, DeliveryOutcome::Duplicate, null, $ip);

            return ['status' => 'duplicate', 'event_id' => $existing->id, 'dispatch' => false];
        });

        if ($result['dispatch']) {
            ProcessWebhookEvent::dispatch($result['event_id']);
        }

        return ['status' => $result['status'], 'event_id' => $result['event_id']];
    }

    /**
     * @return array{event_id: string, event_type: string, resource_id: string|null, sequence: int|null, payload: array<mixed>}
     */
    private function extract(Provider $provider, string $body): array
    {
        try {
            $payload = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw WebhookRejected::badPayload('Body is not valid JSON.');
        }

        if (! is_array($payload) || array_is_list($payload)) {
            throw WebhookRejected::badPayload('Body must be a JSON object.');
        }

        $eventId = data_get($payload, $provider->idPath);
        $eventType = data_get($payload, $provider->typePath);

        if (! $this->isIdentifier($eventId) || ! is_string($eventType) || $eventType === '') {
            throw WebhookRejected::badPayload('Payload is missing the event id or type.');
        }

        $resource = $provider->resourcePath ? data_get($payload, $provider->resourcePath) : null;
        $sequence = $provider->sequencePath ? data_get($payload, $provider->sequencePath) : null;

        if ($sequence !== null && (! is_int($sequence) || $sequence < 0)) {
            throw WebhookRejected::badPayload('The ordering value must be a non-negative integer.');
        }

        return [
            'event_id' => (string) $eventId,
            'event_type' => Str::limit($eventType, 120, ''),
            'resource_id' => $this->isIdentifier($resource) ? (string) $resource : null,
            'sequence' => $sequence,
            'payload' => $payload,
        ];
    }

    private function isIdentifier(mixed $value): bool
    {
        return (is_string($value) && $value !== '' && strlen($value) <= 191) || is_int($value);
    }

    private function recordDelivery(string $provider, ?string $eventId, DeliveryOutcome $outcome, ?string $reason, ?string $ip): void
    {
        WebhookDelivery::query()->create([
            'provider' => $provider,
            'webhook_event_id' => $eventId,
            'outcome' => $outcome,
            'reason' => $reason,
            'ip' => $ip,
            'received_at' => now(),
        ]);
    }
}
