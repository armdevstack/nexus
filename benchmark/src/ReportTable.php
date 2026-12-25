<?php

declare(strict_types=1);

namespace Nexus\Benchmark;

/**
 * A table of a backtest report, with the title of its section: a row per project.
 */
final readonly class ReportTable
{
    /**
     * @param list<string> $columns
     * @param list<list<string>> $rows each with a cell per column
     */
    public function __construct(
        public string $title,
        public array $columns,
        public array $rows,
    ) {}
}
