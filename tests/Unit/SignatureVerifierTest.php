<?php

namespace Tests\Unit;

use App\Enums\DeliveryOutcome;
use App\Webhooks\Exceptions\WebhookRejected;
use App\Webhooks\SignatureVerifier;
use App\Webhooks\Signer;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class SignatureVerifierTest extends TestCase
{
    private SignatureVerifier $verifier;

    private Signer $signer;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-03 10:00:00');
        $this->verifier = new SignatureVerifier($this->signer = new Signer());
    }

    public function test_valid_signature_passes(): void
    {
        $header = $this->signer->header('{"a":1}', 'secret');

        $this->verifier->verify('{"a":1}', $header, ['secret'], 300);

        $this->addToAssertionCount(1);
    }

    public function test_any_configured_secret_may_match_for_rotation(): void
    {
        $header = $this->signer->header('{}', 'old-secret');

        $this->verifier->verify('{}', $header, ['new-secret', 'old-secret'], 300);

        $this->addToAssertionCount(1);
    }

    public function test_header_may_carry_several_signatures(): void
    {
        $good = $this->signer->header('{}', 'secret');
        $header = $good.',v1='.str_repeat('a', 64);

        $this->verifier->verify('{}', $header, ['secret'], 300);

        $this->addToAssertionCount(1);
    }

    public function test_changed_body_is_rejected(): void
    {
        $header = $this->signer->header('{"amount":1}', 'secret');

        $this->expectRejection(DeliveryOutcome::RejectedSignature, fn () => $this->verifier->verify('{"amount":2}', $header, ['secret'], 300));
    }

    public function test_missing_malformed_and_unconfigured_are_rejected(): void
    {
        $this->expectRejection(DeliveryOutcome::RejectedSignature, fn () => $this->verifier->verify('{}', null, ['secret'], 300));
        $this->expectRejection(DeliveryOutcome::RejectedSignature, fn () => $this->verifier->verify('{}', 'garbage', ['secret'], 300));
        $this->expectRejection(DeliveryOutcome::RejectedSignature, fn () => $this->verifier->verify('{}', $this->signer->header('{}', 'secret'), [], 300));
    }

    public function test_timestamp_outside_tolerance_is_rejected_in_both_directions(): void
    {
        $old = $this->signer->header('{}', 'secret', now()->timestamp - 301);
        $future = $this->signer->header('{}', 'secret', now()->timestamp + 301);
        $edge = $this->signer->header('{}', 'secret', now()->timestamp - 300);

        $this->expectRejection(DeliveryOutcome::RejectedTimestamp, fn () => $this->verifier->verify('{}', $old, ['secret'], 300));
        $this->expectRejection(DeliveryOutcome::RejectedTimestamp, fn () => $this->verifier->verify('{}', $future, ['secret'], 300));
        $this->verifier->verify('{}', $edge, ['secret'], 300);
    }

    public function test_old_timestamp_cannot_be_forged_by_editing_the_header(): void
    {
        $header = $this->signer->header('{}', 'secret', now()->timestamp - 4000);
        $forged = preg_replace('/t=\d+/', 't='.now()->timestamp, $header);

        $this->expectRejection(DeliveryOutcome::RejectedSignature, fn () => $this->verifier->verify('{}', $forged, ['secret'], 300));
    }

    private function expectRejection(DeliveryOutcome $outcome, callable $call): void
    {
        try {
            $call();
        } catch (WebhookRejected $e) {
            $this->assertSame($outcome, $e->outcome);

            return;
        }

        $this->fail('Expected the delivery to be rejected.');
    }
}
