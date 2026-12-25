<?php

declare(strict_types=1);

namespace Nexus\Laravel;

/**
 * What a config file sets: its values by key, and the code of every other statement, which
 * can compute any of them.
 */
final readonly class ConfigValues
{
    /**
     * @param array<string, ConfigValue> $values by key, in source order
     * @param list<string> $other the code of each statement besides the imports and the
     *                            `return`, such as `declare(strict_types=1)` or a variable the
     *                            values use, printed without comments, in source order
     */
    public function __construct(
        public array $values = [],
        public array $other = [],
    ) {}
}
