<?php

declare(strict_types=1);

namespace Nexus\Check;

use Nexus\Analysis\AnalysisResult;
use Nexus\Diagnostics\Diagnostics;

/**
 * Runs every check on the graph and the code of one analysis, and lists what they find in a
 * stable order.
 */
final readonly class Checker
{
    /**
     * @param list<Check> $checks the checks to run, in this order
     */
    public function __construct(
        private array $checks,
    ) {}

    /**
     * The names of the checks it runs, in order: the names findings, baselines and settings
     * know them by.
     *
     * @return list<string>
     */
    public function names(): array
    {
        return array_map(static fn(Check $check): string => $check->name(), $this->checks);
    }

    /**
     * The checker that runs the same checks but the named ones.
     *
     * @param list<string> $names
     */
    public function skipping(array $names): self
    {
        return new self(array_values(array_filter($this->checks, static fn(Check $check): bool => ! in_array($check->name(), $names, true))));
    }

    /**
     * Runs the checks one after the other. A finding reported twice, such as for two models
     * that share an accessor and a table, is listed once.
     */
    public function check(AnalysisResult $analysis): CheckResult
    {
        $startedAt = hrtime(true);
        $diagnostics = new Diagnostics();
        $findings = [];

        foreach ($this->checks as $check) {
            foreach ($check->check($analysis, $diagnostics->scope($check->name())) as $finding) {
                $findings[$finding->sortKey()] = $finding;
            }
        }

        ksort($findings, SORT_STRING);

        return new CheckResult($analysis, array_values($findings), $analysis->durationSeconds + (hrtime(true) - $startedAt) / 1e9, $diagnostics->all());
    }
}
