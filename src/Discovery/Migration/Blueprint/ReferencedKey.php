<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration\Blueprint;

/**
 * The key a foreignIdFor() column points at unless constrained() names another one.
 */
final readonly class ReferencedKey
{
    /**
     * @param string $table the table the model maps to
     * @param string $column the model's primary key, such as id
     */
    public function __construct(
        public string $table,
        public string $column,
    ) {}
}
