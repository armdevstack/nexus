<?php

declare(strict_types=1);

namespace Nexus\Console\Report;

use Nexus\Analysis\AnalysisResult;
use Nexus\Api\ApiContract;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * One output format of the contract command, chosen with --format.
 */
interface ContractReport
{
    /**
     * Prints the contract of the API resources of the analysis in this format on standard
     * output.
     */
    public function render(AnalysisResult $analysis, ApiContract $contract, SymfonyStyle $io): void;
}
