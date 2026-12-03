<?php

namespace App\Webhooks\Handlers;

use App\Models\WebhookEvent;
use Illuminate\Support\Facades\DB;

/**
 * Keeps the latest known state of each provider resource. Events can arrive out of
 * order, so an event is applied only when it is newer than what is already stored;
 * an older one is recorded as skipped instead of overwriting newer state.
 */
class ProjectionHandler implements EventHandler
{
    public const APPLIED = 'applied';

    public const SKIPPED_STALE = 'skipped_stale';

    public const RECORDED = 'recorded';

    public function handle(WebhookEvent $event): string
    {
        if ($event->resource_id === null) {
            return self::RECORDED;
        }

        $now = now();

        DB::table('resource_states')->insertOrIgnore([
            'provider' => $event->provider,
            'resource_id' => $event->resource_id,
            'state' => 'unknown',
            'last_sequence' => 0,
            'last_event_id' => '',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $current = DB::table('resource_states')
            ->where('provider', $event->provider)
            ->where('resource_id', $event->resource_id)
            ->lockForUpdate()
            ->first();

        $sequence = (int) $event->sequence;
        $isNewer = $sequence > (int) $current->last_sequence
            || ($sequence === (int) $current->last_sequence && strcmp($event->event_id, $current->last_event_id) > 0);

        if (! $isNewer) {
            return self::SKIPPED_STALE;
        }

        DB::table('resource_states')->where('id', $current->id)->update([
            'state' => $this->stateFor($event->event_type),
            'last_sequence' => $sequence,
            'last_event_id' => $event->event_id,
            'updated_at' => $now,
        ]);

        return self::APPLIED;
    }

    private function stateFor(string $eventType): string
    {
        $parts = explode('.', $eventType);

        return end($parts) ?: $eventType;
    }
}
