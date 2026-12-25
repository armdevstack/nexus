<?php

declare(strict_types=1);

namespace Nexus\Benchmark;

/**
 * One version of a PHP file as the oracle compares it.
 */
final readonly class FileTrees
{
    /**
     * @param array<string, ClassTrees> $classes by lowercase name
     * @param string $outside the trees of the code outside classes, imports left out
     */
    public function __construct(
        public array $classes,
        public string $outside,
    ) {}
}
