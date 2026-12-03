<?php

namespace App\Webhooks\Handlers;

use App\Models\WebhookEvent;
use RuntimeException;

/**
 * Handler for the sandbox provider. A payload with data.fail_attempts = N fails until the
 * event has been attempted more than N times in total (replays included), which makes
 * retry, backoff, dead-lettering and replay observable without a flaky downstream.
 */
class SandboxHandler extends ProjectionHandler
{
    public function handle(WebhookEvent $event): string
    {
        $failUntil = (int) data_get($event->payload, 'data.fail_attempts', 0);
        $made = $event->attemptLog()->count();

        if ($made <= $failUntil) {
            throw new RuntimeException("Simulated downstream failure (attempt {$made} of {$failUntil} planned failures).");
        }

        return parent::handle($event);
    }
}
