<?php

namespace App\Webhooks;

use App\Webhooks\Exceptions\WebhookRejected;

class SignatureVerifier
{
    public function __construct(private readonly Signer $signer)
    {
    }

    /**
     * Header format: t=<unix>,v1=<hex>[,v1=<hex>...]. The signed string is "<t>.<raw body>".
     * Any configured secret may match, which allows zero-downtime rotation.
     *
     * @param  list<string>  $secrets
     */
    public function verify(string $body, ?string $header, array $secrets, int $tolerance): void
    {
        if ($secrets === []) {
            throw WebhookRejected::badSignature('No signing secret is configured for this provider.');
        }

        if ($header === null || trim($header) === '') {
            throw WebhookRejected::badSignature('Missing signature header.');
        }

        [$timestamp, $signatures] = $this->parse($header);

        if ($timestamp === null || $signatures === []) {
            throw WebhookRejected::badSignature('Malformed signature header.');
        }

        // Signature first: never reveal timing details to someone who cannot sign.
        if (! $this->anyMatches($timestamp, $body, $secrets, $signatures)) {
            throw WebhookRejected::badSignature('Signature does not match.');
        }

        if (abs(now()->timestamp - $timestamp) > $tolerance) {
            throw WebhookRejected::staleTimestamp('Timestamp is outside the allowed tolerance.');
        }
    }

    /** @return array{0: int|null, 1: list<string>} */
    private function parse(string $header): array
    {
        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');

            if ($key === 't' && ctype_digit($value)) {
                $timestamp = (int) $value;
            } elseif ($key === 'v1' && $value !== '') {
                $signatures[] = strtolower($value);
            }
        }

        return [$timestamp, $signatures];
    }

    /**
     * @param  list<string>  $secrets
     * @param  list<string>  $signatures
     */
    private function anyMatches(int $timestamp, string $body, array $secrets, array $signatures): bool
    {
        $matched = false;

        foreach ($secrets as $secret) {
            $expected = $this->signer->digest($timestamp, $body, $secret);

            foreach ($signatures as $candidate) {
                $matched = hash_equals($expected, $candidate) || $matched;
            }
        }

        return $matched;
    }
}
