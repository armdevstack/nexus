<?php

declare(strict_types=1);

namespace Nexus\Console\Report;

use Nexus\Analysis\AnalysisResult;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * One output format of the analyze command, chosen with --format.
 */
interface Report
{
    /**
     * Prints the result of `analyze` in this format on standard output.
     *
     * @param string $indexPath where the index was written, relative to the project when it
     *                          is inside it
     */
    public function render(AnalysisResult $result, string $indexPath, SymfonyStyle $io): void;
}
