<?php

namespace App\Webhooks\Exceptions;

use App\Enums\DeliveryOutcome;
use RuntimeException;

class WebhookRejected extends RuntimeException
{
    public function __construct(
        public readonly DeliveryOutcome $outcome,
        public readonly int $httpStatus,
        string $message,
    ) {
        parent::__construct($message);
    }

    public static function badSignature(string $why): self
    {
        return new self(DeliveryOutcome::RejectedSignature, 401, $why);
    }

    public static function staleTimestamp(string $why): self
    {
        return new self(DeliveryOutcome::RejectedTimestamp, 400, $why);
    }

    public static function badPayload(string $why, int $status = 422): self
    {
        return new self(DeliveryOutcome::RejectedPayload, $status, $why);
    }
}
