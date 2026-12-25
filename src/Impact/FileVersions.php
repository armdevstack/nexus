<?php

declare(strict_types=1);

namespace Nexus\Impact;

/**
 * A changed file before and after the change.
 */
final readonly class FileVersions
{
    /**
     * @param string $path relative to the project root
     * @param string $before the content before the change, empty for a new file
     * @param string $after the content now
     * @param int $firstChange the first changed line now, where what a change removed is shown
     */
    public function __construct(
        public string $path,
        public string $before,
        public string $after,
        public int $firstChange,
    ) {}
}
