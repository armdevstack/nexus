<?php

declare(strict_types=1);

namespace Nexus\Benchmark;

/**
 * A file a commit changed, as `git diff --name-status` lists it.
 */
final readonly class ChangedFile
{
    /**
     * @param string $status A for added, D for deleted, M for modified, T for a changed type
     */
    public function __construct(
        public string $status,
        public string $path,
    ) {}
}
