<?php

namespace App\Webhooks;

class BackoffPolicy
{
    /** Seconds to wait after the given failed attempt (1-based): base * 2^(attempt-1), capped. */
    public function delay(int $attempt): int
    {
        $base = (int) config('webhooks.backoff.base');
        $cap = (int) config('webhooks.backoff.cap');

        return (int) min($cap, $base * (2 ** max(0, $attempt - 1)));
    }
}
