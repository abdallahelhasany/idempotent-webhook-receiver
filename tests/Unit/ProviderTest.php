<?php

namespace Tests\Unit;

use App\Webhooks\Exceptions\UnknownProvider;
use App\Webhooks\Handlers\EventHandler;
use App\Webhooks\Provider;
use Tests\TestCase;

class ProviderTest extends TestCase
{
    public function test_find_reads_the_provider_definition_from_config(): void
    {
        config(['webhooks.providers.acme' => [
            'secrets' => ['one', 'two'],
            'id' => 'event.id',
            'type' => 'event.kind',
            'sequence' => 'event.seq',
            'resource' => 'event.target',
            'handler' => \App\Webhooks\Handlers\ProjectionHandler::class,
        ]]);

        $provider = Provider::find('acme');

        $this->assertSame('acme', $provider->name);
        $this->assertSame(['one', 'two'], $provider->secrets);
        $this->assertSame('event.id', $provider->idPath);
        $this->assertSame('event.kind', $provider->typePath);
        $this->assertSame('event.seq', $provider->sequencePath);
        $this->assertSame('event.target', $provider->resourcePath);
    }

    public function test_ordering_and_resource_paths_are_optional_and_secrets_default_to_none(): void
    {
        config(['webhooks.providers.minimal' => [
            'id' => 'id',
            'type' => 'type',
            'handler' => \App\Webhooks\Handlers\SandboxHandler::class,
        ]]);

        $provider = Provider::find('minimal');

        $this->assertSame([], $provider->secrets);
        $this->assertNull($provider->sequencePath);
        $this->assertNull($provider->resourcePath);
    }

    public function test_unknown_provider_throws(): void
    {
        $this->expectException(UnknownProvider::class);

        Provider::find('does-not-exist');
    }

    public function test_every_configured_provider_is_complete_and_has_a_valid_handler(): void
    {
        foreach (array_keys(config('webhooks.providers')) as $name) {
            $provider = Provider::find($name);

            $this->assertNotSame('', $provider->idPath, "{$name} needs an id path");
            $this->assertNotSame('', $provider->typePath, "{$name} needs a type path");
            $this->assertTrue(
                is_subclass_of($provider->handler, EventHandler::class),
                "{$name} handler must implement EventHandler",
            );
        }
    }
}
