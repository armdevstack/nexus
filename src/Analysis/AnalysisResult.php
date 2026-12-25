<?php

declare(strict_types=1);

namespace Nexus\Analysis;

use Nexus\Diagnostics\Diagnostic;
use Nexus\Graph\Graph;
use Nexus\Php\CallGraph;
use Nexus\Php\ClassIndex;
use Nexus\Project\Project;

/**
 * The graph of a project as one analysis built it, with the diagnostics it recorded, the
 * classes and the calls it read, and how long it took.
 */
final readonly class AnalysisResult
{
    /**
     * @param list<Diagnostic> $diagnostics
     * @param ClassIndex $classes the project classes the analysis read
     * @param CallGraph $calls the calls the analysis followed, with the code it read of each
     *                         method, for the impact of a change to follow again
     */
    public function __construct(
        public Project $project,
        public Graph $graph,
        public array $diagnostics,
        public float $durationSeconds,
        public ClassIndex $classes,
        public CallGraph $calls,
    ) {}

    /**
     * The counts of the graph that both reports of `analyze` show.
     */
    public function summary(): GraphSummary
    {
        return GraphSummary::of($this->graph);
    }
}
