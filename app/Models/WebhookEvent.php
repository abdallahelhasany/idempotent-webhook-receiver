<?php

namespace App\Models;

use App\Enums\EventStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WebhookEvent extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'status' => EventStatus::class,
            'sequence' => 'integer',
            'received_at' => 'datetime',
            'next_attempt_at' => 'datetime',
            'locked_at' => 'datetime',
            'processed_at' => 'datetime',
            'dead_lettered_at' => 'datetime',
        ];
    }

    public function attemptLog(): HasMany
    {
        return $this->hasMany(WebhookAttempt::class)->orderBy('id');
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class)->orderBy('id');
    }
}
