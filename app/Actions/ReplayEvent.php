<?php

namespace App\Actions;

use App\Enums\EventStatus;
use App\Jobs\ProcessWebhookEvent;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Webhooks\Exceptions\EventNotReplayable;
use Illuminate\Support\Facades\DB;

class ReplayEvent
{
    /** @throws EventNotReplayable */
    public function __invoke(WebhookEvent $event, User $actor): WebhookEvent
    {
        $replayed = DB::transaction(function () use ($event, $actor) {
            // Conditional update: two people clicking replay at once cannot both succeed.
            return WebhookEvent::query()
                ->whereKey($event->id)
                ->where('status', EventStatus::DeadLetter->value)
                ->update([
                    'status' => EventStatus::Received->value,
                    'attempts' => 0,
                    'outcome' => null,
                    'next_attempt_at' => null,
                    'locked_at' => null,
                    'dead_lettered_at' => null,
                    'replay_count' => DB::raw('replay_count + 1'),
                    'replayed_by' => $actor->id,
                    'updated_at' => now(),
                ]);
        });

        if ($replayed === 0) {
            throw new EventNotReplayable('Only dead-lettered events can be replayed.');
        }

        ProcessWebhookEvent::dispatch($event->id);

        return $event->refresh();
    }
}
