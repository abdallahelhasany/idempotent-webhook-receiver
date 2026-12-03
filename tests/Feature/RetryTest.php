<?php

namespace Tests\Feature;

use App\Enums\EventStatus;
use App\Models\WebhookAttempt;
use App\Models\WebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class RetryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-03 10:00:00');
    }

    public function test_a_failure_is_still_acknowledged_and_scheduled_with_backoff(): void
    {
        $this->deliver('sandbox', $this->sandboxEvent('sbx_1', 2))->assertOk()->assertJsonPath('status', 'accepted');

        $event = WebhookEvent::sole();
        $this->assertSame(EventStatus::Failed, $event->status);
        $this->assertSame(1, $event->attempts);
        $this->assertSame('2026-12-03 10:00:30', $event->next_attempt_at->toDateTimeString());
        $this->assertStringContainsString('Simulated downstream failure', $event->last_error);
    }

    public function test_retry_waits_for_backoff_then_backs_off_exponentially_until_it_succeeds(): void
    {
        $this->deliver('sandbox', $this->sandboxEvent('sbx_2', 2))->assertOk();

        $this->artisan('webhooks:retry-due')->expectsOutput('Dispatched 0 event(s).')->assertSuccessful();
        $this->assertSame(1, WebhookEvent::sole()->attempts);

        $this->travel(31)->seconds();
        $this->artisan('webhooks:retry-due')->expectsOutput('Dispatched 1 event(s).')->assertSuccessful();

        $event = WebhookEvent::sole();
        $this->assertSame(2, $event->attempts);
        $this->assertSame(EventStatus::Failed, $event->status);
        $this->assertSame('2026-12-03 10:01:31', $event->next_attempt_at->toDateTimeString(), 'second delay is 60s');

        $this->travel(59)->seconds();
        $this->artisan('webhooks:retry-due')->assertSuccessful();
        $this->assertSame(2, WebhookEvent::sole()->attempts, 'not due yet');

        $this->travel(2)->seconds();
        $this->artisan('webhooks:retry-due')->assertSuccessful();

        $event = WebhookEvent::sole();
        $this->assertSame(EventStatus::Processed, $event->status);
        $this->assertSame(3, $event->attempts);
        $this->assertNull($event->last_error);
        $this->assertSame(['failed', 'failed', 'succeeded'], WebhookAttempt::orderBy('id')->pluck('status')->all());
        $this->assertDatabaseHas('resource_states', ['resource_id' => 'ord_sbx_2']);
    }

    public function test_a_failed_attempt_rolls_back_what_the_handler_wrote(): void
    {
        $this->deliver('sandbox', $this->sandboxEvent('sbx_3', 1))->assertOk();

        $this->assertDatabaseCount('resource_states', 0);
    }

    public function test_exhausting_the_attempts_dead_letters_the_event(): void
    {
        $this->deliver('sandbox', $this->sandboxEvent('sbx_dead', 99))->assertOk();

        foreach ([31, 61] as $wait) {
            $this->travel($wait)->seconds();
            $this->artisan('webhooks:retry-due')->assertSuccessful();
        }

        $event = WebhookEvent::sole();
        $this->assertSame(EventStatus::DeadLetter, $event->status);
        $this->assertSame(3, $event->attempts);
        $this->assertNotNull($event->dead_lettered_at);
        $this->assertNull($event->next_attempt_at);
        $this->assertSame(3, WebhookAttempt::where('status', 'failed')->count());

        $this->travel(2)->hours();
        $this->artisan('webhooks:retry-due')->expectsOutput('Dispatched 0 event(s).')->assertSuccessful();
        $this->assertSame(3, WebhookEvent::sole()->attempts, 'dead letters are never retried automatically');
    }

    public function test_backoff_is_capped(): void
    {
        config(['webhooks.max_attempts' => 12, 'webhooks.backoff' => ['base' => 30, 'cap' => 100]]);
        $this->deliver('sandbox', $this->sandboxEvent('sbx_cap', 99))->assertOk();

        foreach ([31, 61, 101] as $wait) {
            $this->travel($wait)->seconds();
            $this->artisan('webhooks:retry-due')->assertSuccessful();
        }

        $event = WebhookEvent::sole();
        $this->assertSame(4, $event->attempts);
        $this->assertSame(100, (int) now()->diffInSeconds($event->next_attempt_at));
    }

    public function test_received_events_that_were_never_picked_up_are_recovered(): void
    {
        config(['queue.default' => 'null']);
        $this->deliver('payments', $this->paymentEvent('evt_orphan'))->assertOk();
        $this->assertSame(EventStatus::Received, WebhookEvent::sole()->status);

        config(['queue.default' => 'sync']);
        $this->travel(11)->minutes();
        $this->artisan('webhooks:retry-due')->expectsOutput('Dispatched 1 event(s).')->assertSuccessful();

        $this->assertSame(EventStatus::Processed, WebhookEvent::sole()->status);
    }
}
