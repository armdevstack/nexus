<?php

declare(strict_types=1);

namespace Nexus\Check;

use Nexus\Analysis\AnalysisResult;
use Nexus\Diagnostics\Diagnostic;
use Nexus\Project\PathPatterns;

/**
 * What the checks found in one analysis of the project, what they could not read, and how long
 * the analysis and the checks took.
 */
final readonly class CheckResult
{
    /**
     * @param list<Finding> $findings each once, sorted; with a baseline, only those it does not
     *                                accept
     * @param list<Diagnostic> $checkDiagnostics what the checks could not read
     * @param int $accepted how many findings a baseline accepted, which are not listed
     * @param list<BaselineEntry> $resolved the findings a baseline accepts that the checks no
     *                                      longer found
     * @param bool $failsOnResolved whether such findings fail the run, as the settings of a
     *                              project that keeps its baseline current ask
     */
    public function __construct(
        public AnalysisResult $analysis,
        public array $findings,
        public float $durationSeconds,
        private array $checkDiagnostics = [],
        public int $accepted = 0,
        public array $resolved = [],
        public bool $failsOnResolved = false,
    ) {}

    /**
     * Whether the run fails: on a finding, or on a finding the baseline accepts that is gone
     * when the project asks for that.
     */
    public function failed(): bool
    {
        return $this->findings !== [] || ($this->failsOnResolved && $this->resolved !== []);
    }

    /**
     * The result without the findings, and the columns the checks could not check, in the
     * paths the patterns match, as a project leaves out code it does not mean to fix.
     */
    public function skippingPaths(PathPatterns $paths): self
    {
        return new self(
            $this->analysis,
            array_values(array_filter($this->findings, static fn(Finding $finding): bool => ! $paths->matches($finding->location->file))),
            $this->durationSeconds,
            array_values(array_filter($this->checkDiagnostics, static fn(Diagnostic $diagnostic): bool => $diagnostic->location === null || ! $paths->matches($diagnostic->location->file))),
            $this->accepted,
            $this->resolved,
            $this->failsOnResolved,
        );
    }

    /**
     * The result with the findings the baseline accepts left out and counted, and the
     * findings of the baseline the checks no longer found.
     *
     * @param bool $failOnResolved whether those fail the run, so that the baseline is
     *                             generated again as soon as a finding in it is fixed
     */
    public function withBaseline(Baseline $baseline, bool $failOnResolved = false): self
    {
        $match = $baseline->match($this->findings);

        return new self($this->analysis, $match->findings, $this->durationSeconds, $this->checkDiagnostics, $match->accepted, $match->resolved, $failOnResolved);
    }

    /**
     * @return list<Diagnostic> those of the analysis and of the checks, sorted
     */
    public function diagnostics(): array
    {
        $diagnostics = [...$this->analysis->diagnostics, ...$this->checkDiagnostics];
        usort($diagnostics, static fn(Diagnostic $first, Diagnostic $second): int => strcmp($first->sortKey(), $second->sortKey()));

        return $diagnostics;
    }

    /**
     * @return list<Diagnostic> what the checks themselves could not read, sorted: the
     *                          constructs a check skipped, which no finding covers
     */
    public function checkDiagnostics(): array
    {
        return $this->checkDiagnostics;
    }
}
