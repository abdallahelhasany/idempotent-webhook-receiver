<?php

namespace Tests\Feature;

use App\Enums\DeliveryOutcome;
use App\Enums\EventStatus;
use App\Models\WebhookDelivery;
use App\Models\WebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IntakeTest extends TestCase
{
    use RefreshDatabase;

    public function test_valid_signed_delivery_is_accepted_and_processed(): void
    {
        $this->deliver('payments', $this->paymentEvent('evt_1'))
            ->assertOk()
            ->assertJsonPath('status', 'accepted');

        $event = WebhookEvent::sole();
        $this->assertSame('evt_1', $event->event_id);
        $this->assertSame('invoice.paid', $event->event_type);
        $this->assertSame('in_1', $event->resource_id);
        $this->assertSame(EventStatus::Processed, $event->status);
        $this->assertSame(1, $event->attempts);
        $this->assertDatabaseHas('resource_states', ['provider' => 'payments', 'resource_id' => 'in_1', 'state' => 'paid']);
        $this->assertSame(DeliveryOutcome::Accepted, WebhookDelivery::sole()->outcome);
    }

    public function test_bad_signature_is_rejected_and_nothing_is_stored(): void
    {
        $this->deliver('payments', $this->paymentEvent(), 'wrong-secret')
            ->assertStatus(401)
            ->assertJsonPath('error', 'Signature does not match.');

        $this->assertSame(0, WebhookEvent::count());
        $this->assertSame(DeliveryOutcome::RejectedSignature, WebhookDelivery::sole()->outcome);
    }

    public function test_missing_signature_header_is_rejected(): void
    {
        $this->deliverRaw('payments', json_encode($this->paymentEvent()), null)->assertStatus(401);

        $this->assertSame(0, WebhookEvent::count());
    }

    public function test_body_tampered_after_signing_is_rejected(): void
    {
        $body = json_encode($this->paymentEvent('evt_1'));
        $signature = app(\App\Webhooks\Signer::class)->header($body, 'payments-secret-current');

        $this->deliverRaw('payments', str_replace('evt_1', 'evt_2', $body), $signature)->assertStatus(401);

        $this->assertSame(0, WebhookEvent::count());
    }

    public function test_stale_timestamp_is_rejected(): void
    {
        $this->deliver('payments', $this->paymentEvent(), null, now()->timestamp - 301)
            ->assertStatus(400)
            ->assertJsonPath('error', 'Timestamp is outside the allowed tolerance.');

        $this->assertSame(0, WebhookEvent::count());
        $this->assertSame(DeliveryOutcome::RejectedTimestamp, WebhookDelivery::sole()->outcome);
    }

    public function test_replaying_a_captured_request_after_the_window_fails(): void
    {
        $body = json_encode($this->paymentEvent('evt_captured'));
        $signature = app(\App\Webhooks\Signer::class)->header($body, 'payments-secret-current');

        $this->deliverRaw('payments', $body, $signature)->assertOk();

        $this->travel(10)->minutes();

        $this->deliverRaw('payments', $body, $signature)->assertStatus(400);
        $this->assertSame(1, WebhookEvent::count());
        $this->assertSame(0, WebhookEvent::sole()->duplicate_count);
    }

    public function test_previous_secret_is_accepted_during_rotation(): void
    {
        $this->deliver('payments', $this->paymentEvent('evt_rot'), 'payments-secret-previous')->assertOk();

        $this->assertSame(1, WebhookEvent::count());
    }

    public function test_unknown_provider_is_a_404(): void
    {
        $this->deliverRaw('nope', '{}', 't=1,v1=aa')->assertNotFound();
    }

    public function test_provider_without_a_secret_rejects_everything(): void
    {
        config(['webhooks.providers.shipping.secrets' => []]);

        $this->deliver('shipping', ['event_id' => 'a', 'event' => 'shipment.created'], 'anything')->assertStatus(401);
    }

    public function test_signed_but_malformed_payloads_are_422(): void
    {
        $sign = fn (string $body) => app(\App\Webhooks\Signer::class)->header($body, 'payments-secret-current');

        $this->deliverRaw('payments', 'not json', $sign('not json'))->assertStatus(422);
        $this->deliverRaw('payments', '[1,2]', $sign('[1,2]'))->assertStatus(422);
        $this->deliver('payments', ['type' => 'invoice.paid'])->assertStatus(422);
        $this->deliver('payments', ['id' => 'evt_9'])->assertStatus(422);
        $this->deliver('payments', ['id' => 'evt_9', 'type' => 'x', 'created' => 'yesterday'])->assertStatus(422);

        $this->assertSame(0, WebhookEvent::count());
        $this->assertSame(5, WebhookDelivery::where('outcome', DeliveryOutcome::RejectedPayload)->count());
    }

    public function test_oversized_body_is_refused(): void
    {
        config(['webhooks.max_body_bytes' => 100]);

        $this->deliver('payments', $this->paymentEvent() + ['pad' => str_repeat('x', 200)])->assertStatus(413);

        $this->assertSame(0, WebhookEvent::count());
    }

    public function test_each_provider_reads_its_own_payload_shape(): void
    {
        $this->deliver('shipping', ['event_id' => 'ship_1', 'event' => 'shipment.created', 'sequence' => 4, 'shipment' => ['id' => 'shp_1']])->assertOk();

        $event = WebhookEvent::sole();
        $this->assertSame('shipping', $event->provider);
        $this->assertSame('ship_1', $event->event_id);
        $this->assertSame(4, $event->sequence);
        $this->assertSame('shp_1', $event->resource_id);
    }

    public function test_same_event_id_from_different_providers_is_not_a_duplicate(): void
    {
        $this->deliver('payments', $this->paymentEvent('shared_id'))->assertOk()->assertJsonPath('status', 'accepted');
        $this->deliver('sandbox', $this->sandboxEvent('shared_id', 0))->assertOk()->assertJsonPath('status', 'accepted');

        $this->assertSame(2, WebhookEvent::count());
    }
}
