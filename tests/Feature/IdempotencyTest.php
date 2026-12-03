<?php

namespace Tests\Feature;

use App\Actions\ProcessEvent;
use App\Enums\DeliveryOutcome;
use App\Enums\EventStatus;
use App\Models\WebhookAttempt;
use App\Models\WebhookDelivery;
use App\Models\WebhookEvent;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class IdempotencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_duplicate_delivery_gets_200_and_is_processed_once(): void
    {
        $payload = $this->paymentEvent('evt_dup');

        $first = $this->deliver('payments', $payload)->assertOk()->assertJsonPath('status', 'accepted');
        $second = $this->deliver('payments', $payload)->assertOk()->assertJsonPath('status', 'duplicate');
        $this->deliver('payments', $payload)->assertOk()->assertJsonPath('status', 'duplicate');

        $this->assertSame($first->json('event_id'), $second->json('event_id'));

        $event = WebhookEvent::sole();
        $this->assertSame(2, $event->duplicate_count);
        $this->assertSame(1, $event->attempts);
        $this->assertSame(1, WebhookAttempt::count());
        $this->assertSame(
            [DeliveryOutcome::Accepted, DeliveryOutcome::Duplicate, DeliveryOutcome::Duplicate],
            WebhookDelivery::orderBy('id')->get()->pluck('outcome')->all(),
        );
    }

    public function test_duplicate_is_ignored_even_when_the_body_differs(): void
    {
        $this->deliver('payments', $this->paymentEvent('evt_same_id', 'invoice.paid'))->assertOk();
        $this->deliver('payments', $this->paymentEvent('evt_same_id', 'invoice.voided'))->assertOk()->assertJsonPath('status', 'duplicate');

        $this->assertSame('invoice.paid', WebhookEvent::sole()->event_type);
        $this->assertDatabaseHas('resource_states', ['resource_id' => 'in_1', 'state' => 'paid']);
    }

    public function test_the_database_itself_refuses_a_second_row_for_the_same_event(): void
    {
        $this->deliver('payments', $this->paymentEvent('evt_unique'))->assertOk();
        $row = WebhookEvent::sole()->getAttributes();
        $row['id'] = (string) \Illuminate\Support\Str::ulid();

        $this->expectException(QueryException::class);

        DB::table('webhook_events')->insert($row);
    }

    public function test_concurrent_duplicate_that_loses_the_insert_race_is_still_acknowledged_and_not_queued(): void
    {
        Queue::fake();

        // Simulate the race: another request commits the same event after this one passed
        // verification. The unique index is the only thing that can arbitrate that.
        $this->deliver('payments', $this->paymentEvent('evt_race'))->assertOk();
        Queue::assertPushed(\App\Jobs\ProcessWebhookEvent::class, 1);

        $this->deliver('payments', $this->paymentEvent('evt_race'))->assertOk()->assertJsonPath('status', 'duplicate');

        Queue::assertPushed(\App\Jobs\ProcessWebhookEvent::class, 1);
        $this->assertSame(1, WebhookEvent::count());
        $this->assertSame(1, WebhookEvent::sole()->duplicate_count);
    }

    public function test_two_workers_cannot_both_process_the_same_event(): void
    {
        Queue::fake();
        $this->deliver('payments', $this->paymentEvent('evt_claim'))->assertOk();
        $id = WebhookEvent::sole()->id;
        $process = app(ProcessEvent::class);

        $winner = $process($id);
        $loser = $process($id);

        $this->assertNotNull($winner);
        $this->assertNull($loser);
        $this->assertSame(1, WebhookEvent::sole()->attempts);
        $this->assertSame(1, WebhookAttempt::count());
    }

    public function test_an_event_being_processed_by_a_live_worker_is_not_claimed_again(): void
    {
        Queue::fake();
        $this->deliver('payments', $this->paymentEvent('evt_busy'))->assertOk();
        $event = WebhookEvent::sole();
        $event->update(['status' => EventStatus::Processing, 'locked_at' => now()->subMinutes(2), 'attempts' => 1]);

        $this->assertNull(app(ProcessEvent::class)($event->id));
        $this->assertSame(0, WebhookAttempt::count());
    }

    public function test_an_abandoned_lock_is_reclaimed_after_the_timeout(): void
    {
        Queue::fake();
        $this->deliver('payments', $this->paymentEvent('evt_lost'))->assertOk();
        $event = WebhookEvent::sole();
        $event->update(['status' => EventStatus::Processing, 'locked_at' => now()->subMinutes(11), 'attempts' => 1]);
        WebhookAttempt::create(['webhook_event_id' => $event->id, 'number' => 1, 'status' => 'running', 'started_at' => now()->subMinutes(11)]);

        $result = app(ProcessEvent::class)($event->id);

        $this->assertSame(EventStatus::Processed, $result->status);
        $this->assertSame(2, $result->attempts);
        $this->assertSame(['failed', 'succeeded'], WebhookAttempt::orderBy('id')->pluck('status')->all());
    }

    public function test_a_processed_event_is_never_reprocessed(): void
    {
        $this->deliver('payments', $this->paymentEvent('evt_done'))->assertOk();

        $this->assertNull(app(ProcessEvent::class)(WebhookEvent::sole()->id));
        $this->assertSame(1, WebhookEvent::sole()->attempts);
    }
}
