<?php

declare(strict_types=1);

namespace Nexus\Laravel;

/**
 * One value a config file sets, at the key Laravel reads it by.
 */
final readonly class ConfigValue
{
    /**
     * @param string $key the key in dot notation, the file first, as in
     *                    `database.connections.mysql.host`
     * @param string $code the code of the value, printed without comments; a list, an empty
     *                     array or any other value that is not an array with written keys
     *                     is one value
     * @param int $line the line the value starts on
     */
    public function __construct(
        public string $key,
        public string $code,
        public int $line,
    ) {}
}
