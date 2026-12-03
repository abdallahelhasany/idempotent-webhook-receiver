<?php

namespace App\Providers;

use App\Models\WebhookEvent;
use App\Policies\WebhookEventPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::policy(WebhookEvent::class, WebhookEventPolicy::class);
    }
}
