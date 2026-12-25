<?php

declare(strict_types=1);

namespace Nexus\Analysis;

/**
 * Reads one area of a Laravel application into the graph, such as its migrations or routes.
 * A bad file becomes a diagnostic and the collector goes on.
 */
interface Collector
{
    /**
     * The area the collector fills, as diagnostics name their source: `migrations`, `routes`.
     */
    public function name(): string;

    /**
     * Whether collecting boots the project or runs any of its code, as artisan does.
     */
    public function runsProjectCode(): bool;

    /**
     * @throws CollectorFailed when the whole area cannot be collected
     */
    public function collect(AnalysisContext $context): void;
}
