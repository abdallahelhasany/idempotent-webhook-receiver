<?php

namespace App\Webhooks\Handlers;

use App\Models\WebhookEvent;

interface EventHandler
{
    /**
     * Apply the event. Runs inside a database transaction, so a thrown exception
     * rolls back everything the handler wrote. Returns a short outcome label.
     */
    public function handle(WebhookEvent $event): string;
}
