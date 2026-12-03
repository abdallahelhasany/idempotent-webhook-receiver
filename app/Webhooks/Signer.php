<?php

namespace App\Webhooks;

class Signer
{
    /** Builds the value of the X-Webhook-Signature header: t=<unix>,v1=<hmac>. */
    public function header(string $body, string $secret, ?int $timestamp = null): string
    {
        $timestamp ??= now()->timestamp;

        return sprintf('t=%d,v1=%s', $timestamp, $this->digest($timestamp, $body, $secret));
    }

    public function digest(int $timestamp, string $body, string $secret): string
    {
        return hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }
}
