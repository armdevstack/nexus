<?php

declare(strict_types=1);

namespace Nexus\Api;

use Nexus\Analysis\AnalysisResult;
use Nexus\Diagnostics\Diagnostic;

/**
 * The contract of the project compared with the one at a base revision: what each was read
 * from, and every change between them.
 */
final readonly class ContractComparison
{
    /**
     * @param AnalysisResult $analysis the analysis of the project as it is on disk
     * @param string $base the revision the contract is compared with, as it was named, such
     *                     as `main`
     * @param string $baseCommit the merge base of that revision and HEAD, whose files were
     *                           read
     * @param list<Diagnostic> $baseDiagnostics what the analysis of the files of the base
     *                                          commit reported
     * @param list<ContractChange> $changes as {@see ContractComparer::changes()} lists them
     */
    public function __construct(
        public AnalysisResult $analysis,
        public string $base,
        public string $baseCommit,
        public array $baseDiagnostics,
        public array $changes,
    ) {}

    /**
     * The changes after which the JSON may be JSON that a client of the contract at the base
     * does not take.
     *
     * @return list<ContractChange>
     */
    public function breaking(): array
    {
        return array_values(array_filter($this->changes, static fn(ContractChange $change): bool => $change->kind->breaks()));
    }
}
