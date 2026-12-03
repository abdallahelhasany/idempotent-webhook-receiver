<?php

use App\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/{provider}', WebhookController::class)
    ->where('provider', '[a-z0-9\-]+')
    ->name('webhooks.receive');
