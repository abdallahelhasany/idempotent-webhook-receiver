<?php

namespace Database\Seeders;

use App\Actions\ProcessEvent;
use App\Actions\ReceiveWebhook;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Webhooks\Provider;
use App\Webhooks\Signer;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class DatabaseSeeder extends Seeder
{
    public function run(ReceiveWebhook $receive, ProcessEvent $process, Signer $signer): void
    {
        User::query()->updateOrCreate(['email' => 'admin@example.com'], [
            'name' => 'Admin', 'password' => 'password', 'role' => User::ROLE_ADMIN,
        ]);
        User::query()->updateOrCreate(['email' => 'viewer@example.com'], [
            'name' => 'Viewer', 'password' => 'password', 'role' => User::ROLE_VIEWER,
        ]);

        // Demo traffic goes through the real intake path, signed with the configured secrets.
        $send = function (string $providerName, array $payload, ?int $at = null) use ($receive, $signer) {
            $provider = Provider::find($providerName);
            $body = json_encode($payload, JSON_UNESCAPED_SLASHES);
            $header = $signer->header($body, $provider->secrets[0], $at);

            return $receive($provider, $body, $header, '203.0.113.'.random_int(2, 200));
        };

        $base = now()->timestamp;

        $send('payments', ['id' => 'evt_1001', 'type' => 'invoice.created', 'created' => $base - 900, 'data' => ['object' => ['id' => 'in_501', 'amount' => 4900]]]);
        $send('payments', ['id' => 'evt_1001', 'type' => 'invoice.created', 'created' => $base - 900, 'data' => ['object' => ['id' => 'in_501', 'amount' => 4900]]]);
        $send('payments', ['id' => 'evt_1001', 'type' => 'invoice.created', 'created' => $base - 900, 'data' => ['object' => ['id' => 'in_501', 'amount' => 4900]]]);
        $send('payments', ['id' => 'evt_1003', 'type' => 'invoice.paid', 'created' => $base - 600, 'data' => ['object' => ['id' => 'in_501', 'amount' => 4900]]]);
        // Arrives after the paid event but happened earlier: recorded, not applied.
        $send('payments', ['id' => 'evt_1002', 'type' => 'invoice.finalized', 'created' => $base - 750, 'data' => ['object' => ['id' => 'in_501', 'amount' => 4900]]]);
        $send('payments', ['id' => 'evt_1004', 'type' => 'invoice.created', 'created' => $base - 300, 'data' => ['object' => ['id' => 'in_502', 'amount' => 12000]]]);
        $send('shipping', ['event_id' => 'ship_77', 'event' => 'shipment.created', 'sequence' => 1, 'shipment' => ['id' => 'shp_9001']]);
        $send('shipping', ['event_id' => 'ship_78', 'event' => 'shipment.delivered', 'sequence' => 3, 'shipment' => ['id' => 'shp_9001']]);
        $send('shipping', ['event_id' => 'ship_78', 'event' => 'shipment.delivered', 'sequence' => 3, 'shipment' => ['id' => 'shp_9001']]);

        // The retry scenarios start in the past so every recorded time stays at or before now.
        Carbon::setTestNow(now()->subMinutes(20));
        $base = now()->timestamp;

        // Fails twice, then succeeds on the third attempt.
        $flaky = $send('sandbox', ['id' => 'sbx_flaky', 'type' => 'order.synced', 'created' => $base - 200, 'data' => ['fail_attempts' => 2, 'object' => ['id' => 'ord_31']]]);
        $this->advanceAttempts($process, $flaky['event_id'], 2);

        // Fails every time within the retry budget: ends up dead-lettered and can be replayed.
        $dead = $send('sandbox', ['id' => 'sbx_dead', 'type' => 'order.synced', 'created' => $base - 100, 'data' => ['fail_attempts' => 99, 'object' => ['id' => 'ord_32']]]);
        $this->advanceAttempts($process, $dead['event_id'], (int) config('webhooks.max_attempts') - 1);

        Carbon::setTestNow();
        $base = now()->timestamp;

        // Still inside its backoff window.
        $retrying = $send('sandbox', ['id' => 'sbx_retry', 'type' => 'order.synced', 'created' => $base - 50, 'data' => ['fail_attempts' => 99, 'object' => ['id' => 'ord_33']]]);
        unset($retrying);

        // Rejected traffic, for the dashboard's rejection list.
        try {
            $provider = Provider::find('payments');
            $receive($provider, '{"id":"evt_x","type":"invoice.paid"}', 't='.$base.',v1='.str_repeat('0', 64), '198.51.100.23');
        } catch (\App\Webhooks\Exceptions\WebhookRejected) {
        }
        try {
            $body = '{"id":"evt_old","type":"invoice.paid"}';
            $stale = $base - 3600;
            $receive($provider, $body, $signer->header($body, $provider->secrets[0], $stale), '198.51.100.24');
        } catch (\App\Webhooks\Exceptions\WebhookRejected) {
        }
    }

    /** Runs failing retries by moving the clock past each backoff window (the caller restores it). */
    private function advanceAttempts(ProcessEvent $process, string $eventId, int $retries): void
    {
        for ($i = 0; $i < $retries; $i++) {
            $next = WebhookEvent::query()->find($eventId)?->next_attempt_at;
            if ($next === null) {
                break;
            }
            Carbon::setTestNow($next->copy()->addSecond());
            $process($eventId);
        }
    }
}
