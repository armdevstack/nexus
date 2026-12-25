<?php

declare(strict_types=1);

namespace Nexus\Benchmark;

/**
 * What the oracle found a commit changed.
 */
final readonly class OracleChanges
{
    /**
     * @param array<string, true> $methods "class::method", lowercase
     * @param array<string, true> $bodies class names, lowercase
     * @param int $phpFiles the PHP files the commit added or changed
     */
    public function __construct(
        public array $methods = [],
        public array $bodies = [],
        public int $phpFiles = 0,
    ) {}

    /**
     * The changes of both together, as the oracle adds up the files of a commit.
     */
    public function plus(self $other): self
    {
        return new self($this->methods + $other->methods, $this->bodies + $other->bodies, $this->phpFiles + $other->phpFiles);
    }
}
