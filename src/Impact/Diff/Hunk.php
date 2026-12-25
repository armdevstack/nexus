<?php

declare(strict_types=1);

namespace Nexus\Impact\Diff;

/**
 * One changed region of a file: the lines it holds now and the lines it held before.
 */
final readonly class Hunk
{
    /**
     * @param int $start the first line of the region in the current file; for lines that were
     *                   only removed, the current line they followed (0 for the top of the file)
     * @param int $count how many lines of the current file the region holds
     * @param list<string> $replaced the lines the region held before, without their line ends
     */
    public function __construct(
        public int $start,
        public int $count,
        public array $replaced = [],
    ) {}

    /**
     * @return list<int> the lines of the current file the region holds
     */
    public function lines(): array
    {
        return $this->count === 0 ? [] : range($this->start, $this->start + $this->count - 1);
    }
}
