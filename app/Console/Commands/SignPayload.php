<?php

namespace App\Console\Commands;

use App\Webhooks\Provider;
use App\Webhooks\Signer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('webhooks:sign {provider} {body : Raw JSON body}')]
#[Description('Print the X-Webhook-Signature header for a payload, using the provider secret (for manual testing)')]
class SignPayload extends Command
{
    public function handle(Signer $signer): int
    {
        $provider = Provider::find($this->argument('provider'));

        if ($provider->secrets === []) {
            $this->error('No secret is configured for this provider.');

            return self::FAILURE;
        }

        $this->line($signer->header($this->argument('body'), $provider->secrets[0]));

        return self::SUCCESS;
    }
}
