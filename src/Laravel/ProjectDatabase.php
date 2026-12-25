<?php

declare(strict_types=1);

namespace Nexus\Laravel;

/**
 * The database driver of the default connection of a project, and how its committed files
 * tell it.
 */
final readonly class ProjectDatabase
{
    /**
     * @param DatabaseDriver|null $driver the driver; null when the files do not tell it
     * @param string $source how the files tell the driver, or why they do not, a sentence for
     *                       the reader of a contract
     */
    public function __construct(
        public ?DatabaseDriver $driver,
        public string $source,
    ) {}
}
