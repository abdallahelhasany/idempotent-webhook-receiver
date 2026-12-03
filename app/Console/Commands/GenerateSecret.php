<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('webhooks:secret')]
#[Description('Generate a random signing secret to put in .env')]
class GenerateSecret extends Command
{
    public function handle(): int
    {
        $this->line(bin2hex(random_bytes(32)));

        return self::SUCCESS;
    }
}
