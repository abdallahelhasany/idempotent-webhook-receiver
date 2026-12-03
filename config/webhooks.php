<?php

use App\Webhooks\Handlers\ProjectionHandler;
use App\Webhooks\Handlers\SandboxHandler;

return [
    // Seconds a signed timestamp may differ from server time, in either direction.
    'tolerance' => (int) env('WEBHOOK_TOLERANCE', 300),

    // Requests larger than this are refused before any hashing happens.
    'max_body_bytes' => 1_048_576,

    // Total processing attempts before an event is dead-lettered.
    'max_attempts' => (int) env('WEBHOOK_MAX_ATTEMPTS', 5),

    // Retry delay is base * 2^(attempt - 1) seconds, capped.
    'backoff' => ['base' => 30, 'cap' => 3600],

    // A "processing" event whose worker vanished is reclaimed after this long.
    'lock_timeout_minutes' => 10,

    /*
     * Each provider has its own secrets (the second one supports rotation) and tells
     * the receiver where to find the event id, type, ordering value and resource id
     * in its JSON payload (dot notation).
     */
    'providers' => [
        'payments' => [
            'secrets' => array_values(array_filter([
                env('WEBHOOK_PAYMENTS_SECRET'), env('WEBHOOK_PAYMENTS_SECRET_PREVIOUS'),
            ])),
            'id' => 'id',
            'type' => 'type',
            'sequence' => 'created',
            'resource' => 'data.object.id',
            'handler' => ProjectionHandler::class,
        ],
        'shipping' => [
            'secrets' => array_values(array_filter([
                env('WEBHOOK_SHIPPING_SECRET'), env('WEBHOOK_SHIPPING_SECRET_PREVIOUS'),
            ])),
            'id' => 'event_id',
            'type' => 'event',
            'sequence' => 'sequence',
            'resource' => 'shipment.id',
            'handler' => ProjectionHandler::class,
        ],
        // Fault-injection provider: payload data.fail_attempts makes the first N attempts fail.
        'sandbox' => [
            'secrets' => array_values(array_filter([
                env('WEBHOOK_SANDBOX_SECRET'), env('WEBHOOK_SANDBOX_SECRET_PREVIOUS'),
            ])),
            'id' => 'id',
            'type' => 'type',
            'sequence' => 'created',
            'resource' => 'data.object.id',
            'handler' => SandboxHandler::class,
        ],
    ],
];
