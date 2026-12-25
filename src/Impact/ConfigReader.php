<?php

declare(strict_types=1);

namespace Nexus\Impact;

use Nexus\Laravel\ConfigRead;

/**
 * A method of the project and the config keys it reads.
 */
final readonly class ConfigReader
{
    /**
     * @param string $class the class, trait or enum that declares the method
     * @param non-empty-list<ConfigRead> $reads in source order
     */
    public function __construct(
        public string $class,
        public string $method,
        public array $reads,
    ) {}

    /**
     * @return ConfigRead|null the first read whose value the change changes
     */
    public function readOf(ConfigChange $change): ?ConfigRead
    {
        return array_find($this->reads, static fn(ConfigRead $read): bool => $read->reads($change->key));
    }
}
