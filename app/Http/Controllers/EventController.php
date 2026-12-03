<?php

namespace App\Http\Controllers;

use App\Enums\DeliveryOutcome;
use App\Enums\EventStatus;
use App\Http\Requests\EventIndexRequest;
use App\Models\WebhookAttempt;
use App\Models\WebhookDelivery;
use App\Models\WebhookEvent;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class EventController extends Controller
{
    public function index(EventIndexRequest $request): View
    {
        Gate::authorize('viewAny', WebhookEvent::class);

        $events = WebhookEvent::query()
            ->when($request->validated('status'), fn ($q, $status) => $q->where('status', $status))
            ->when($request->validated('provider'), fn ($q, $provider) => $q->where('provider', $provider))
            ->when($request->validated('q'), fn ($q, $term) => $q->where(fn ($w) => $w
                ->where('event_id', 'like', "%{$term}%")
                ->orWhere('event_type', 'like', "%{$term}%")
                ->orWhere('resource_id', 'like', "%{$term}%")))
            ->orderByDesc('received_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $byStatus = WebhookEvent::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return view('events.index', [
            'events' => $events,
            'filters' => $request->validated(),
            'providers' => array_keys(config('webhooks.providers')),
            'statuses' => EventStatus::cases(),
            'stats' => [
                'received' => (int) $byStatus->sum(),
                'processed' => (int) ($byStatus[EventStatus::Processed->value] ?? 0),
                'retrying' => (int) ($byStatus[EventStatus::Failed->value] ?? 0),
                'dead' => (int) ($byStatus[EventStatus::DeadLetter->value] ?? 0),
                'duplicates' => (int) WebhookEvent::query()->sum('duplicate_count'),
                'attempts' => WebhookAttempt::query()->count(),
                'rejected' => WebhookDelivery::query()
                    ->whereNotIn('outcome', [DeliveryOutcome::Accepted->value, DeliveryOutcome::Duplicate->value])
                    ->count(),
            ],
            'rejections' => WebhookDelivery::query()
                ->whereNotIn('outcome', [DeliveryOutcome::Accepted->value, DeliveryOutcome::Duplicate->value])
                ->latest('id')
                ->limit(5)
                ->get(),
        ]);
    }

    public function show(WebhookEvent $event): View
    {
        Gate::authorize('view', $event);

        return view('events.show', [
            'event' => $event->load(['attemptLog', 'deliveries']),
        ]);
    }
}
