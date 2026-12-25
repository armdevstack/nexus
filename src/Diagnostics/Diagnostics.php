<?php

declare(strict_types=1);

namespace Nexus\Diagnostics;

use Nexus\Graph\SourceLocation;

/**
 * Collects the diagnostics of an analysis, each problem once, and lists them in a stable order.
 */
final class Diagnostics
{
    /**
     * Keyed by sort key, so a statement that runs once per loop entry is reported once.
     *
     * @var array<string, Diagnostic>
     */
    private array $diagnostics = [];

    /**
     * A scope that records into these diagnostics for one source, such as a collector.
     *
     * @param string $source the collector or the step the diagnostics come from, such as
     *                       `migrations`
     */
    public function scope(string $source): DiagnosticScope
    {
        return new DiagnosticScope($this, $source);
    }

    /**
     * Records that a whole part of the result is missing, such as a collector that could not
     * run because artisan failed to boot.
     *
     * @param string $source the collector or the step that found the problem
     */
    public function warning(string $source, string $message, ?SourceLocation $location = null): void
    {
        $this->add(new Diagnostic(Severity::Warning, $source, $message, $location));
    }

    /**
     * Records that one construct was skipped, such as a file with a syntax error.
     *
     * @param string $source the collector or the step that found the problem
     */
    public function notice(string $source, string $message, ?SourceLocation $location = null): void
    {
        $this->add(new Diagnostic(Severity::Notice, $source, $message, $location));
    }

    /**
     * @return list<Diagnostic> each problem once, warnings first, then by source, location and
     *                          message
     */
    public function all(): array
    {
        $diagnostics = $this->diagnostics;
        ksort($diagnostics, SORT_STRING);

        return array_values($diagnostics);
    }

    private function add(Diagnostic $diagnostic): void
    {
        $this->diagnostics[$diagnostic->sortKey()] = $diagnostic;
    }
}
