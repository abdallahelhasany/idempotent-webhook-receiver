<?php

namespace Tests\Feature;

use App\Enums\EventStatus;
use App\Models\User;
use App\Models\WebhookAttempt;
use App\Models\WebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ReplayTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-03 10:00:00');
    }

    private function deadLetter(int $failAttempts = 3): WebhookEvent
    {
        $this->deliver('sandbox', $this->sandboxEvent('sbx_dead', $failAttempts))->assertOk();

        foreach ([31, 61] as $wait) {
            $this->travel($wait)->seconds();
            $this->artisan('webhooks:retry-due')->assertSuccessful();
        }

        return WebhookEvent::sole();
    }

    public function test_admin_replays_a_dead_letter_and_it_is_processed(): void
    {
        $event = $this->deadLetter(3);
        $admin = User::factory()->admin()->create();
        $this->assertSame(EventStatus::DeadLetter, $event->status);

        $this->actingAs($admin)->post("/events/{$event->id}/replay")
            ->assertRedirect("/events/{$event->id}")
            ->assertSessionHas('status', 'Event queued for replay.');

        $event->refresh();
        $this->assertSame(EventStatus::Processed, $event->status);
        $this->assertSame(1, $event->replay_count);
        $this->assertSame($admin->id, $event->replayed_by);
        $this->assertSame(1, $event->attempts, 'attempt counter restarts for the replay');
        $this->assertNull($event->dead_lettered_at);
        $this->assertNull($event->last_error);
        $this->assertDatabaseHas('resource_states', ['resource_id' => 'ord_sbx_dead']);
    }

    public function test_replay_keeps_the_full_attempt_history(): void
    {
        $event = $this->deadLetter(3);

        $this->actingAs(User::factory()->admin()->create())->post("/events/{$event->id}/replay");

        $attempts = WebhookAttempt::orderBy('id')->get();
        $this->assertSame([0, 0, 0, 1], $attempts->pluck('cycle')->all());
        $this->assertSame(['failed', 'failed', 'failed', 'succeeded'], $attempts->pluck('status')->all());
    }

    public function test_a_replay_that_fails_again_goes_back_through_retries_and_dead_letters_again(): void
    {
        $event = $this->deadLetter(99);

        $this->actingAs(User::factory()->admin()->create())->post("/events/{$event->id}/replay");

        $event->refresh();
        $this->assertSame(EventStatus::Failed, $event->status);
        $this->assertSame(1, $event->attempts);
        $this->assertSame(1, $event->replay_count);

        foreach ([31, 61] as $wait) {
            $this->travel($wait)->seconds();
            $this->artisan('webhooks:retry-due')->assertSuccessful();
        }

        $this->assertSame(EventStatus::DeadLetter, $event->refresh()->status);
    }

    public function test_viewers_cannot_replay(): void
    {
        $event = $this->deadLetter();

        $this->actingAs(User::factory()->create())->post("/events/{$event->id}/replay")->assertForbidden();

        $this->assertSame(EventStatus::DeadLetter, $event->refresh()->status);
        $this->assertSame(0, $event->replay_count);
    }

    public function test_only_dead_letters_can_be_replayed(): void
    {
        $this->deliver('payments', $this->paymentEvent('evt_ok'))->assertOk();
        $event = WebhookEvent::sole();

        $this->actingAs(User::factory()->admin()->create())->post("/events/{$event->id}/replay")
            ->assertRedirect("/events/{$event->id}")
            ->assertSessionHas('error', 'Only dead-lettered events can be replayed.');

        $this->assertSame(0, $event->refresh()->replay_count);
        $this->assertSame(1, $event->attempts);
    }

    public function test_a_second_replay_of_the_same_dead_letter_is_refused(): void
    {
        $event = $this->deadLetter(99);
        $admin = User::factory()->admin()->create();
        Queue::fake();

        $this->actingAs($admin)->post("/events/{$event->id}/replay")->assertSessionHas('status');
        $this->actingAs($admin)->post("/events/{$event->id}/replay")->assertSessionHas('error');

        $this->assertSame(1, $event->refresh()->replay_count);
        Queue::assertPushed(\App\Jobs\ProcessWebhookEvent::class, 1);
    }
}
