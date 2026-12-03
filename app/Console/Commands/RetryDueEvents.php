<?php

namespace App\Console\Commands;

use App\Enums\EventStatus;
use App\Jobs\ProcessWebhookEvent;
use App\Models\WebhookEvent;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('webhooks:retry-due')]
#[Description('Dispatch processing for failed events whose backoff has elapsed, and reclaim abandoned locks')]
class RetryDueEvents extends Command
{
    public function handle(): int
    {
        $now = now();
        $cutoff = $now->copy()->subMinutes((int) config('webhooks.lock_timeout_minutes'));

        $ids = WebhookEvent::query()
            ->where(function ($query) use ($now, $cutoff) {
                $query->where(fn ($q) => $q->where('status', EventStatus::Failed->value)->where('next_attempt_at', '<=', $now))
                    ->orWhere(fn ($q) => $q->where('status', EventStatus::Processing->value)->where('locked_at', '<', $cutoff))
                    ->orWhere(fn ($q) => $q->where('status', EventStatus::Received->value)->where('received_at', '<', $cutoff));
            })
            ->orderBy('received_at')
            ->limit(200)
            ->pluck('id');

        foreach ($ids as $id) {
            ProcessWebhookEvent::dispatch($id);
        }

        $this->info("Dispatched {$ids->count()} event(s).");

        return self::SUCCESS;
    }
}
