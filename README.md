# Idempotent Webhook Receiver

A webhook intake service built with Laravel 13 and PHP 8.3. It verifies who sent a request, makes sure each provider event is processed exactly once, retries failures with exponential backoff, dead-letters what cannot be processed, and shows all of it on a dashboard with a manual replay action.

## What it guarantees

| Concern | How it is handled |
| --- | --- |
| Authenticity | Per-provider HMAC-SHA256 over `"<timestamp>.<raw body>"`, compared in constant time. Several secrets per provider are accepted, so secrets can be rotated without downtime. A provider with no secret rejects everything. |
| Replay of old requests | The signed timestamp must be within `WEBHOOK_TOLERANCE` seconds (default 300) of server time, in either direction. The timestamp is part of the signed string, so it cannot be edited. |
| Duplicates | `unique(provider, event_id)` on `webhook_events`, written with an `INSERT OR IGNORE`. Of any number of concurrent deliveries of one event, exactly one inserts. The rest get `200 {"status":"duplicate"}` so the provider stops retrying, and `duplicate_count` goes up. |
| Concurrent workers | Processing is claimed with one conditional `UPDATE`. A worker that loses the claim does nothing. A lock left behind by a crashed worker is reclaimed after 10 minutes. |
| Out-of-order delivery | The `ProjectionHandler` keeps the latest state per resource and applies an event only if its ordering value is newer. Older events that arrive late are stored with outcome `skipped_stale`. Ties are broken by event id. |
| Failures | The handler runs in a transaction, so a failed attempt leaves no partial writes. The delay before attempt *n+1* is `base * 2^(n-1)` seconds, capped (30s, 60s, 120s, ... up to 1h). After `WEBHOOK_MAX_ATTEMPTS` the event becomes `dead_letter` and is never retried automatically. |
| Replay | An admin can replay a dead-lettered event. It is a conditional update, so a double click cannot replay twice. Attempt history is kept across replays. |

Rejected requests (bad signature, stale timestamp, malformed payload) are logged in `webhook_deliveries` and never stored as events.

## Endpoints

`POST /api/webhooks/{provider}` with header `X-Webhook-Signature: t=<unix>,v1=<hex hmac>`.

| Status | Meaning |
| --- | --- |
| 200 `accepted` / `duplicate` | Stored (or already stored). Processing failures are retried internally and never change this. |
| 400 | Timestamp outside tolerance |
| 401 | Missing, malformed or wrong signature |
| 404 | Unknown provider |
| 413 / 422 | Body too large / not a JSON object, or missing event id, type or a valid ordering value |

Providers live in `config/webhooks.php`. Each one declares where to find the event id, type, ordering value and resource id in its payload. Included: `payments`, `shipping`, and `sandbox`, a fault-injection provider whose payload `data.fail_attempts` makes the first N attempts fail so retries, dead-lettering and replay can be demonstrated.

## Run it

```bash
composer install
cp .env.example .env
php artisan key:generate
# put a secret in each WEBHOOK_*_SECRET value:  php artisan webhooks:secret
touch database/database.sqlite
php artisan migrate --seed        # demo traffic plus users
php artisan serve
```

Dashboard: `http://localhost:8000` with `admin@example.com` or `viewer@example.com`, password `password`. Only admins see and can use Replay. Change these accounts before deploying anywhere real.

Retries need the scheduler (`php artisan schedule:work`, or the usual cron entry), which runs `webhooks:retry-due` every minute. The queue connection defaults to `sync`; use `database` or `redis` with a worker in production and the intake response stays fast.

The stylesheet is prebuilt at `public/css/app.css`, so there is no front-end build step.

### Try it by hand

```bash
BODY='{"id":"evt_1","type":"invoice.paid","created":'$(date +%s)',"data":{"object":{"id":"in_1"}}}'
SIG=$(php artisan webhooks:sign payments "$BODY")
curl -i -X POST localhost:8000/api/webhooks/payments -H "X-Webhook-Signature: $SIG" -d "$BODY"
```

Send it twice: the second response is `{"status":"duplicate"}` and the dashboard shows one event with one duplicate.

## Tests

```bash
php artisan test
```

They cover bad and missing signatures, tampered bodies, stale and future timestamps, rotation, malformed payloads, duplicates (including a differing body and an insert-race), claim races between workers, abandoned locks, out-of-order events, exponential backoff and its cap, dead-lettering, manual replay (including permissions and double replay), and the dashboard.

## Limits

- The demo runs on SQLite. Migrations are MySQL-compatible, but row-lock behaviour under real concurrent MySQL load has not been exercised here.
- The ordering value is read from a payload field the provider supplies. Providers without one are processed in arrival order.
- `sandbox` is for demonstration. Remove it from `config/webhooks.php` in a real deployment.
