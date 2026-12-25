<?php

declare(strict_types=1);

namespace Nexus\Benchmark;

use Nexus\Analysis\Analyzer;
use Nexus\Graph\Confidence;
use Nexus\Graph\NodeKind;
use Nexus\Impact\Affected;
use Nexus\Impact\ChangeScope;
use Nexus\Impact\CodeChange;
use Nexus\Impact\ImpactAnalyzer;
use Nexus\Project\BoundedCommand;
use Nexus\Project\ProjectLoader;
use Throwable;

/**
 * Replays the commits of a project and checks how Nexus placed each one against the oracle.
 */
final readonly class Backtest
{
    /**
     * Built from the Nexus services it measures, the oracle it measures them against, and the
     * command that runs git with a time limit.
     */
    public function __construct(
        private ProjectLoader $loader,
        private Analyzer $analyzer,
        private ImpactAnalyzer $impact,
        private Oracle $oracle,
        private BoundedCommand $git,
    ) {}

    /**
     * @param string $clone a git clone of a Laravel project
     * @param callable(CommitResult): bool $measured called after each commit; the replay stops
     *                                             when it returns false
     *
     * @throws BacktestFailed
     */
    public function run(string $clone, string $ref, int $count, callable $measured): ProjectResult
    {
        $directory = realpath($clone);

        if ($directory === false || ! is_dir($directory)) {
            throw BacktestFailed::notFound($clone);
        }

        $history = new GitHistory($this->git, $directory);
        $head = $history->resolve($ref);
        $commits = $history->commits($head, $count);

        if ($commits === []) {
            throw BacktestFailed::noCommits($clone, $ref);
        }

        $worktree = Worktree::open($history, $head);
        memory_reset_peak_usage();
        $results = [];

        try {
            foreach ($commits as $commit) {
                $results[] = $result = $this->measure($history, $worktree, $commit);

                if (! $measured($result)) {
                    break;
                }
            }
        } finally {
            $worktree->remove();
        }

        return new ProjectResult(basename($directory), $head, $results, memory_get_peak_usage(), $history->isShallow());
    }

    private function measure(GitHistory $history, Worktree $worktree, string $commit): CommitResult
    {
        try {
            $worktree->checkout($commit);
            $analysis = $this->analyzer->analyze($this->loader->load($worktree->directory));
            $impact = $this->impact->analyze($analysis, "{$commit}^");
            $oracle = $this->oracle->changes($history, $commit, $analysis->classes);
        } catch (Throwable $failure) {
            // A crash on a real commit is what the backtest is for: it is reported, not thrown.
            return CommitResult::failed($commit, $failure::class . ': ' . $failure->getMessage());
        }

        $actions = $impact->affected(NodeKind::Action);
        $code = $impact->changes->code;

        return new CommitResult(
            commit: $commit,
            phpFiles: $oracle->phpFiles,
            codeChanges: count($code),
            cosmetic: count($impact->changes->cosmetic),
            notTraced: UntracedArea::count($impact->changes->unplaced),
            affectedActions: count($actions),
            certainActions: count(array_filter($actions, static fn(Affected $action): bool => $action->confidence === Confidence::Certain)),
            actions: $analysis->graph->countNodes(NodeKind::Action),
            seconds: $impact->durationSeconds,
            methods: Agreement::between($this->placed($code, ChangeScope::Method), $oracle->methods),
            bodies: Agreement::between($this->placed($code, ChangeScope::Body), $oracle->bodies),
        );
    }

    /**
     * @param list<CodeChange> $changes
     *
     * @return array<string, true> "class::method" for a method, the class for a body, lowercase
     */
    private function placed(array $changes, ChangeScope $scope): array
    {
        $placed = [];

        foreach ($changes as $change) {
            if ($change->scope === $scope) {
                $placed[$scope === ChangeScope::Method ? $change->key() : strtolower($change->class)] = true;
            }
        }

        return $placed;
    }
}
