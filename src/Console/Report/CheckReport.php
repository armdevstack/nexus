<?php

declare(strict_types=1);

namespace Nexus\Console\Report;

use Nexus\Check\CheckResult;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * One output format of the check command, chosen with --format.
 */
interface CheckReport
{
    /**
     * Prints the result of `check` in this format on standard output.
     */
    public function render(CheckResult $result, SymfonyStyle $io): void;
}
