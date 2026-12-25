<?php

declare(strict_types=1);

namespace Nexus\Console\Report;

use Nexus\Analysis\AnalysisResult;
use Nexus\Rules\RulesResult;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * One output format of the rules command, chosen with --format.
 */
interface RulesReport
{
    /**
     * Prints the routes that break a rule of the project in this format on standard output.
     */
    public function render(AnalysisResult $analysis, RulesResult $result, SymfonyStyle $io): void;
}
