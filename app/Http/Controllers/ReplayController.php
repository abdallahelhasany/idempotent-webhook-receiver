<?php

namespace App\Http\Controllers;

use App\Actions\ReplayEvent;
use App\Models\WebhookEvent;
use App\Webhooks\Exceptions\EventNotReplayable;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class ReplayController extends Controller
{
    public function __invoke(Request $request, WebhookEvent $event, ReplayEvent $replay): RedirectResponse
    {
        Gate::authorize('replay', $event);

        try {
            $replay($event, $request->user());
        } catch (EventNotReplayable $e) {
            return redirect()->route('events.show', $event)->with('error', $e->getMessage());
        }

        return redirect()->route('events.show', $event)->with('status', 'Event queued for replay.');
    }
}
