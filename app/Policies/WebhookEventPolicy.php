<?php

namespace App\Policies;

use App\Models\User;
use App\Models\WebhookEvent;

class WebhookEventPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, WebhookEvent $event): bool
    {
        return true;
    }

    public function replay(User $user, WebhookEvent $event): bool
    {
        return $user->isAdmin();
    }
}
