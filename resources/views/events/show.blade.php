@extends('layouts.app')
@section('title', $event->event_type)
@section('content')
<p class="meta"><a href="{{ route('events.index') }}">&larr; All events</a></p>
<div class="title-row">
    <div>
        <h1 class="page-title">{{ $event->event_type }}</h1>
        <p class="meta mono">{{ $event->provider }} · {{ $event->event_id }}</p>
    </div>
    <div class="title-actions">
        @include('partials.status-badge', ['status' => $event->status])
        @can('replay', $event)
            @if ($event->status === \App\Enums\EventStatus::DeadLetter)
                <form method="POST" action="{{ route('events.replay', $event) }}">
                    @csrf
                    <button type="submit" class="btn btn-primary">Replay event</button>
                </form>
            @endif
        @endcan
    </div>
</div>

<section class="grid-2">
    <div class="card">
        <h2 class="section-title">Summary</h2>
        <dl class="facts">
            <div><dt>Received</dt><dd>{{ $event->received_at->format('d M Y, H:i:s') }}</dd></div>
            <div><dt>Attempts</dt><dd>{{ $event->attempts }} of {{ $event->max_attempts }}</dd></div>
            <div><dt>Duplicates ignored</dt><dd>{{ $event->duplicate_count }}</dd></div>
            <div><dt>Replays</dt><dd>{{ $event->replay_count }}</dd></div>
            <div><dt>Resource</dt><dd class="mono">{{ $event->resource_id ?? '—' }}</dd></div>
            <div><dt>Ordering value</dt><dd class="mono">{{ $event->sequence ?? '—' }}</dd></div>
            <div><dt>Outcome</dt><dd>{{ $event->outcome ? str_replace('_', ' ', $event->outcome) : '—' }}</dd></div>
            @if ($event->next_attempt_at)<div><dt>Next retry</dt><dd>{{ $event->next_attempt_at->format('d M, H:i:s') }}</dd></div>@endif
            @if ($event->dead_lettered_at)<div><dt>Dead-lettered</dt><dd>{{ $event->dead_lettered_at->format('d M, H:i:s') }}</dd></div>@endif
        </dl>
        @if ($event->last_error)
            <div class="notice notice-danger"><strong>Last error</strong><br><span class="mono">{{ $event->last_error }}</span></div>
        @endif
    </div>
    <div class="card">
        <h2 class="section-title">Payload</h2>
        <pre class="code">{{ json_encode($event->payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
    </div>
</section>

<section class="card">
    <h2 class="section-title">Processing attempts</h2>
    <div class="table-wrap">
        <table>
            <thead><tr><th class="num">#</th><th>Run</th><th>Started</th><th>Result</th><th>Error</th></tr></thead>
            <tbody>
            @forelse ($event->attemptLog as $attempt)
                <tr>
                    <td class="num">{{ $attempt->number }}</td>
                    <td>{{ $attempt->cycle === 0 ? 'Original' : 'Replay '.$attempt->cycle }}</td>
                    <td class="nowrap">{{ $attempt->started_at->format('d M, H:i:s') }}</td>
                    <td><span class="badge badge-{{ ['succeeded' => 'ok', 'failed' => 'danger'][$attempt->status] ?? 'neutral' }}">{{ ucfirst($attempt->status) }}</span></td>
                    <td class="mono">{{ $attempt->error ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="empty">No attempts yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>

<section class="card">
    <h2 class="section-title">Deliveries</h2>
    <p class="meta">Every time the provider sent this event, including redeliveries ignored as duplicates.</p>
    <div class="table-wrap">
        <table>
            <thead><tr><th>When</th><th>Outcome</th><th>Source IP</th></tr></thead>
            <tbody>
            @foreach ($event->deliveries as $delivery)
                <tr>
                    <td class="nowrap">{{ $delivery->received_at->format('d M, H:i:s') }}</td>
                    <td><span class="badge badge-{{ $delivery->outcome->tone() }}">{{ $delivery->outcome->label() }}</span></td>
                    <td class="mono">{{ $delivery->ip ?? '—' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</section>
@endsection
