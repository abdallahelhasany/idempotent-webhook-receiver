<?php

namespace App\Actions;

use App\Enums\EventStatus;
use App\Models\WebhookAttempt;
use App\Models\WebhookEvent;
use App\Webhooks\BackoffPolicy;
use App\Webhooks\Handlers\EventHandler;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class ProcessEvent
{
    public function __construct(private readonly BackoffPolicy $backoff)
    {
    }

    /**
     * Runs one processing attempt. Returns null when the event is not claimable right now
     * (already processed, being processed by another worker, or not yet due for retry).
     */
    public function __invoke(string $eventId): ?WebhookEvent
    {
        $event = $this->claim($eventId);

        if ($event === null) {
            return null;
        }

        $attempt = WebhookAttempt::query()->create([
            'webhook_event_id' => $event->id,
            'cycle' => $event->replay_count,
            'number' => $event->attempts,
            'status' => 'running',
            'started_at' => now(),
        ]);

        try {
            /** @var EventHandler $handler */
            $handler = app(config("webhooks.providers.{$event->provider}.handler"));
            $outcome = DB::transaction(fn () => $handler->handle($event));
        } catch (Throwable $failure) {
            return $this->fail($event, $attempt, $failure);
        }

        $attempt->update(['status' => 'succeeded', 'finished_at' => now()]);
        $event->update([
            'status' => EventStatus::Processed,
            'outcome' => $outcome,
            'processed_at' => now(),
            'next_attempt_at' => null,
            'locked_at' => null,
            'last_error' => null,
        ]);

        return $event;
    }

    /**
     * Compare-and-swap claim: a single UPDATE decides which worker owns the attempt, so two
     * workers handling the same event can never both run it.
     */
    private function claim(string $eventId): ?WebhookEvent
    {
        $now = now();
        $lockCutoff = $now->copy()->subMinutes((int) config('webhooks.lock_timeout_minutes'));

        $claimed = WebhookEvent::query()
            ->whereKey($eventId)
            ->where(function ($query) use ($now, $lockCutoff) {
                $query->where(function ($q) use ($now) {
                    $q->whereIn('status', [EventStatus::Received->value, EventStatus::Failed->value])
                        ->where(fn ($due) => $due->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', $now));
                })->orWhere(function ($q) use ($lockCutoff) {
                    $q->where('status', EventStatus::Processing->value)->where('locked_at', '<', $lockCutoff);
                });
            })
            ->update([
                'status' => EventStatus::Processing->value,
                'locked_at' => $now,
                'attempts' => DB::raw('attempts + 1'),
                'updated_at' => $now,
            ]);

        if ($claimed === 0) {
            return null;
        }

        // A reclaimed event may have an attempt row left "running" by a vanished worker.
        WebhookAttempt::query()
            ->where('webhook_event_id', $eventId)
            ->where('status', 'running')
            ->update(['status' => 'failed', 'error' => 'Worker stopped before finishing; lock expired.', 'finished_at' => $now]);

        return WebhookEvent::query()->findOrFail($eventId);
    }

    private function fail(WebhookEvent $event, WebhookAttempt $attempt, Throwable $failure): WebhookEvent
    {
        $message = Str::limit(class_basename($failure).': '.$failure->getMessage(), 900);
        $attempt->update(['status' => 'failed', 'error' => $message, 'finished_at' => now()]);

        if ($event->attempts >= $event->max_attempts) {
            $event->update([
                'status' => EventStatus::DeadLetter,
                'dead_lettered_at' => now(),
                'next_attempt_at' => null,
                'locked_at' => null,
                'last_error' => $message,
            ]);

            return $event;
        }

        $event->update([
            'status' => EventStatus::Failed,
            'next_attempt_at' => now()->addSeconds($this->backoff->delay($event->attempts)),
            'locked_at' => null,
            'last_error' => $message,
        ]);

        return $event;
    }
}
