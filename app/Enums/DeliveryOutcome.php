<?php

namespace App\Enums;

enum DeliveryOutcome: string
{
    case Accepted = 'accepted';
    case Duplicate = 'duplicate';
    case RejectedSignature = 'rejected_signature';
    case RejectedTimestamp = 'rejected_timestamp';
    case RejectedPayload = 'rejected_payload';

    public function label(): string
    {
        return match ($this) {
            self::Accepted => 'Accepted',
            self::Duplicate => 'Duplicate ignored',
            self::RejectedSignature => 'Bad signature',
            self::RejectedTimestamp => 'Stale timestamp',
            self::RejectedPayload => 'Bad payload',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Accepted => 'ok',
            self::Duplicate => 'neutral',
            default => 'danger',
        };
    }
}
