<?php

namespace Tests\Feature;

use App\Models\WebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OutOfOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_older_event_arriving_late_does_not_overwrite_newer_state(): void
    {
        $this->deliver('payments', $this->paymentEvent('evt_paid', 'invoice.paid', 2000))->assertOk();
        $this->deliver('payments', $this->paymentEvent('evt_created', 'invoice.created', 1000))->assertOk();

        $this->assertDatabaseHas('resource_states', ['resource_id' => 'in_1', 'state' => 'paid', 'last_sequence' => 2000]);
        $this->assertSame('applied', WebhookEvent::where('event_id', 'evt_paid')->sole()->outcome);
        $this->assertSame('skipped_stale', WebhookEvent::where('event_id', 'evt_created')->sole()->outcome);
    }

    public function test_events_in_order_each_advance_the_state(): void
    {
        $this->deliver('payments', $this->paymentEvent('evt_a', 'invoice.created', 1000))->assertOk();
        $this->deliver('payments', $this->paymentEvent('evt_b', 'invoice.paid', 2000))->assertOk();

        $this->assertDatabaseHas('resource_states', ['resource_id' => 'in_1', 'state' => 'paid']);
        $this->assertSame(['applied', 'applied'], WebhookEvent::orderBy('received_at')->orderBy('id')->pluck('outcome')->all());
    }

    public function test_equal_ordering_values_are_resolved_deterministically(): void
    {
        $this->deliver('payments', $this->paymentEvent('evt_b', 'invoice.paid', 1500))->assertOk();
        $this->deliver('payments', $this->paymentEvent('evt_a', 'invoice.created', 1500))->assertOk();

        $this->assertDatabaseHas('resource_states', ['resource_id' => 'in_1', 'state' => 'paid']);
    }

    public function test_different_resources_do_not_interfere(): void
    {
        $this->deliver('payments', $this->paymentEvent('evt_1', 'invoice.paid', 5000, 'in_1'))->assertOk();
        $this->deliver('payments', $this->paymentEvent('evt_2', 'invoice.created', 100, 'in_2'))->assertOk();

        $this->assertDatabaseHas('resource_states', ['resource_id' => 'in_2', 'state' => 'created']);
    }

    public function test_events_without_a_resource_are_recorded_without_touching_state(): void
    {
        $this->deliver('payments', ['id' => 'evt_ping', 'type' => 'ping', 'created' => 1])->assertOk();

        $this->assertSame('recorded', WebhookEvent::sole()->outcome);
        $this->assertDatabaseCount('resource_states', 0);
    }
}
