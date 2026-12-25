<?php

declare(strict_types=1);

namespace Nexus\Impact;

use Nexus\Analysis\AnalysisResult;
use Nexus\Diagnostics\Diagnostic;
use Nexus\Graph\NodeKind;

/**
 * What an impact analysis found: the changes as Nexus placed them, the nodes they can affect,
 * the tests to run when a coverage report was given, and how long it all took.
 */
final readonly class ImpactResult
{
    /**
     * The kinds of node a change can reach, from the most visible outside the application.
     */
    public const array KINDS = [NodeKind::Route, NodeKind::Action, NodeKind::Job, NodeKind::Listener, NodeKind::Resource, NodeKind::Model, NodeKind::Table, NodeKind::Migration];

    /**
     * @param string|null $base the revision the changes are measured from; null for changes
     *                          named before they are made
     * @param list<Affected> $affected by kind, then by id
     * @param TestSelection|null $tests the tests to run; null without a coverage report
     * @param list<Diagnostic> $coverageDiagnostics what the coverage report and the casts of the
     *                                             models did not let Nexus read
     */
    public function __construct(
        public AnalysisResult $analysis,
        public ?string $base,
        public ChangeSet $changes,
        public array $affected,
        public float $durationSeconds,
        public ?TestSelection $tests = null,
        private array $coverageDiagnostics = [],
    ) {}

    /**
     * @return list<Diagnostic> those of the analysis, the coverage report and the casts, sorted
     */
    public function diagnostics(): array
    {
        $diagnostics = [...$this->analysis->diagnostics, ...$this->coverageDiagnostics];
        usort($diagnostics, static fn(Diagnostic $first, Diagnostic $second): int => strcmp($first->sortKey(), $second->sortKey()));

        return $diagnostics;
    }

    /**
     * @return list<Affected> the affected nodes of the kind, by id
     */
    public function affected(NodeKind $kind): array
    {
        return array_values(array_filter($this->affected, static fn(Affected $affected): bool => $affected->node->kind === $kind));
    }
}
