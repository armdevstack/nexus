<?php

declare(strict_types=1);

namespace Nexus\Impact;

/**
 * The methods of the project that read config, for a changed value to reach them.
 */
final readonly class ConfigReaders
{
    /**
     * @param array<string, ConfigReader> $byMethod the declaring class and the method,
     *                                              lowercase, as `MethodCode::key()` names
     *                                              them => the reader
     */
    public function __construct(
        public array $byMethod = [],
    ) {}

    /**
     * @param string $method as `MethodCode::key()` names it
     */
    public function of(string $method): ?ConfigReader
    {
        return $this->byMethod[$method] ?? null;
    }

    /**
     * @return list<ConfigReader> the methods that read the changed value, by declaring class
     *                            and method
     */
    public function readersOf(ConfigChange $change): array
    {
        return array_values(array_filter($this->byMethod, static fn(ConfigReader $reader): bool => $reader->readOf($change) !== null));
    }
}
