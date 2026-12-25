<?php

declare(strict_types=1);

namespace Nexus\Console\Report;

use Nexus\Api\ContractComparison;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * A format of `contract:changes`: the changes to the JSON of the API resources since a base
 * revision.
 */
interface ContractChangesReport
{
    /**
     * Prints the changes of the comparison in this format on standard output.
     */
    public function render(ContractComparison $comparison, SymfonyStyle $io): void;
}
