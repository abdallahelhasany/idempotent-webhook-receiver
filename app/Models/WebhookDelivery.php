<?php

namespace App\Models;

use App\Enums\DeliveryOutcome;
use Illuminate\Database\Eloquent\Model;

class WebhookDelivery extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'outcome' => DeliveryOutcome::class,
            'received_at' => 'datetime',
        ];
    }
}
