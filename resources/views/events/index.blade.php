@extends('layouts.app')
@section('title', 'Events')
@section('content')
<h1 class="page-title">Webhook events</h1>
<p class="meta lead">Everything received, what was ignored as a duplicate, and what needs attention.</p>

<section class="stats">
    <div class="card stat"><span class="stat-label">Events received</span><span class="stat-value">{{ number_format($stats['received']) }}</span></div>
    <div class="card stat"><span class="stat-label">Processed</span><span class="stat-value ok">{{ number_format($stats['processed']) }}</span></div>
    <div class="card stat"><span class="stat-label">Duplicates ignored</span><span class="stat-value">{{ number_format($stats['duplicates']) }}</span></div>
    <div class="card stat"><span class="stat-label">Retrying</span><span class="stat-value warn">{{ number_format($stats['retrying']) }}</span></div>
    <div class="card stat"><span class="stat-label">Dead letter</span><span class="stat-value danger">{{ number_format($stats['dead']) }}</span></div>
    <div class="card stat"><span class="stat-label">Rejected deliveries</span><span class="stat-value">{{ number_format($stats['rejected']) }}</span></div>
</section>

<section class="card">
    <form method="GET" action="{{ route('events.index') }}" class="filters">
        <label class="field">
            <span>Search</span>
            <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Event id, type or resource">
        </label>
        <label class="field">
            <span>Provider</span>
            <select name="provider">
                <option value="">All providers</option>
                @foreach ($providers as $provider)
                    <option value="{{ $provider }}" @selected(($filters['provider'] ?? '') === $provider)>{{ $provider }}</option>
                @endforeach
            </select>
        </label>
        <label class="field">
            <span>Status</span>
            <select name="status">
                <option value="">All statuses</option>
                @foreach ($statuses as $status)
                    <option value="{{ $status->value }}" @selected(($filters['status'] ?? '') === $status->value)>{{ $status->label() }}</option>
                @endforeach
            </select>
        </label>
        <div class="filter-actions">
            <button type="submit" class="btn btn-secondary">Filter</button>
            <a href="{{ route('events.index') }}" class="btn btn-quiet">Reset</a>
        </div>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
            <tr>
                <th>Received</th>
                <th>Provider</th>
                <th>Event</th>
                <th>Status</th>
                <th class="num">Attempts</th>
                <th class="num">Duplicates</th>
                <th>Next retry</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($events as $event)
                <tr>
                    <td class="nowrap">{{ $event->received_at->format('d M, H:i:s') }}</td>
                    <td>{{ $event->provider }}</td>
                    <td>
                        <a href="{{ route('events.show', $event) }}">{{ $event->event_type }}</a>
                        <div class="meta mono">{{ $event->event_id }}</div>
                    </td>
                    <td>@include('partials.status-badge', ['status' => $event->status])
                        @if ($event->outcome === 'skipped_stale')<div class="meta">older than current state</div>@endif
                    </td>
                    <td class="num">{{ $event->attempts }} / {{ $event->max_attempts }}</td>
                    <td class="num">{{ $event->duplicate_count }}</td>
                    <td class="nowrap">{{ $event->next_attempt_at?->format('H:i:s') ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="empty">No events match these filters.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="pager">{{ $events->links('partials.pagination') }}</div>
</section>

@if ($rejections->isNotEmpty())
<section class="card">
    <h2 class="section-title">Recent rejected deliveries</h2>
    <p class="meta">Requests that failed verification. They are logged but never stored as events.</p>
    <div class="table-wrap">
        <table>
            <thead><tr><th>When</th><th>Provider</th><th>Reason</th><th>Source IP</th></tr></thead>
            <tbody>
            @foreach ($rejections as $delivery)
                <tr>
                    <td class="nowrap">{{ $delivery->received_at->format('d M, H:i:s') }}</td>
                    <td>{{ $delivery->provider }}</td>
                    <td><span class="badge badge-{{ $delivery->outcome->tone() }}">{{ $delivery->outcome->label() }}</span> <span class="meta">{{ $delivery->reason }}</span></td>
                    <td class="mono">{{ $delivery->ip }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</section>
@endif
@endsection
