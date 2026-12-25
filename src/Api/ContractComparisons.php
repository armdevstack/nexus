<?php

declare(strict_types=1);

namespace Nexus\Api;

use Nexus\Analysis\AnalysisResult;

/**
 * Compares the contract of the project with the one at a base revision, each read from an
 * analysis of the source only: of the files on disk, and of the files git holds of the merge
 * base of the revision and HEAD.
 */
final readonly class ContractComparisons
{
    /**
     * @param ContractReader $contracts reads the contract of each analysis
     * @param ContractComparer $comparer lists the changes from one contract to the other
     */
    public function __construct(
        private ContractReader $contracts,
        private ContractComparer $comparer,
    ) {}

    /**
     * @param AnalysisResult $analysis the project as it is on disk
     * @param AnalysisResult $baseAnalysis the project at the base commit
     * @param string $base the revision as it was named, such as `main`
     * @param string $baseCommit the merge base of the revision and HEAD
     */
    public function compare(AnalysisResult $analysis, AnalysisResult $baseAnalysis, string $base, string $baseCommit): ContractComparison
    {
        $changes = $this->comparer->changes($this->contracts->read($baseAnalysis), $this->contracts->read($analysis));

        return new ContractComparison($analysis, $base, $baseCommit, $baseAnalysis->diagnostics, $changes);
    }
}
