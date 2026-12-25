<?php

declare(strict_types=1);

namespace Nexus\Analysis;

use Nexus\Diagnostics\Diagnostics;
use Nexus\Graph\Graph;
use Nexus\Laravel\ProjectEvents;
use Nexus\Php\CallGraph;
use Nexus\Php\ClassIndex;
use Nexus\Project\Project;

/**
 * What every collector of one analysis shares: the project, its classes, the calls its code
 * makes and the listeners of its events, the graph the collectors fill in turn, and the
 * diagnostics they record.
 */
final readonly class AnalysisContext
{
    /**
     * @param ClassIndex $classes the classes, traits, interfaces and enums of the project,
     *                            indexed before any collector runs
     * @param Graph $graph the graph the collectors fill, each reading what earlier ones added
     * @param CallGraph $calls the methods each method reaches, read before any collector runs
     *                         and shared by all, so the code of each method is read once
     * @param ProjectEvents $events the listeners of the events of the project, read before any
     *                              collector runs
     */
    public function __construct(
        public Project $project,
        public ClassIndex $classes,
        public Graph $graph,
        public Diagnostics $diagnostics,
        public CallGraph $calls,
        public ProjectEvents $events,
    ) {}
}
