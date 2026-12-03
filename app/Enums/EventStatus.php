<?php

namespace App\Enums;

enum EventStatus: string
{
    case Received = 'received';
    case Processing = 'processing';
    case Failed = 'failed';
    case Processed = 'processed';
    case DeadLetter = 'dead_letter';

    public function label(): string
    {
        return match ($this) {
            self::Received => 'Received',
            self::Processing => 'Processing',
            self::Failed => 'Retrying',
            self::Processed => 'Processed',
            self::DeadLetter => 'Dead letter',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Processed => 'ok',
            self::Failed => 'warn',
            self::DeadLetter => 'danger',
            self::Received, self::Processing => 'neutral',
        };
    }
}
