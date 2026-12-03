<?php

namespace App\Webhooks;

use App\Webhooks\Exceptions\UnknownProvider;

final readonly class Provider
{
    /** @param list<string> $secrets */
    public function __construct(
        public string $name,
        public array $secrets,
        public string $idPath,
        public string $typePath,
        public ?string $sequencePath,
        public ?string $resourcePath,
        public string $handler,
    ) {
    }

    public static function find(string $name): self
    {
        $config = config("webhooks.providers.{$name}");

        if (! is_array($config)) {
            throw new UnknownProvider("Unknown provider [{$name}].");
        }

        return new self(
            name: $name,
            secrets: $config['secrets'] ?? [],
            idPath: $config['id'],
            typePath: $config['type'],
            sequencePath: $config['sequence'] ?? null,
            resourcePath: $config['resource'] ?? null,
            handler: $config['handler'],
        );
    }
}
