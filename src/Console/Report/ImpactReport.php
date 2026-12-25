<?php

declare(strict_types=1);

namespace Nexus\Console\Report;

use Nexus\Impact\ImpactResult;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * One output format of the impact command, chosen with --format.
 */
interface ImpactReport
{
    /**
     * Prints the result of `impact` in this format on standard output.
     */
    public function render(ImpactResult $result, SymfonyStyle $io): void;
}
