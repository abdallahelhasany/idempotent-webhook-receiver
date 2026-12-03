<?php

namespace Tests\Unit;

use App\Webhooks\BackoffPolicy;
use Tests\TestCase;

class BackoffPolicyTest extends TestCase
{
    public function test_delay_doubles_each_attempt_up_to_the_cap(): void
    {
        config(['webhooks.backoff' => ['base' => 30, 'cap' => 300]]);
        $policy = new BackoffPolicy();

        $this->assertSame([30, 60, 120, 240, 300, 300], array_map($policy->delay(...), [1, 2, 3, 4, 5, 6]));
    }
}
