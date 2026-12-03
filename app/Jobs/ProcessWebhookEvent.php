<?php

namespace App\Jobs;

use App\Actions\ProcessEvent;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;

class ProcessWebhookEvent implements ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 1;

    public function __construct(public readonly string $eventId)
    {
    }

    public function handle(ProcessEvent $process): void
    {
        // Failures are recorded and rescheduled by the action itself, so the job never throws.
        $process($this->eventId);
    }
}
