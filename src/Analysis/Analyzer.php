<?php

declare(strict_types=1);

namespace Nexus\Analysis;

use Nexus\Diagnostics\Diagnostics;
use Nexus\Graph\Graph;
use Nexus\Php\ClassIndexer;
use Nexus\Project\Project;

/**
 * Builds the graph of a project: indexes its classes, reads its code with what Laravel does
 * for it, such as the bindings of the service container and the listeners of the events, then
 * runs its collectors, each of which fills one area, such as migrations, models, routes,
 * actions, jobs or listeners.
 */
final readonly class Analyzer
{
    private const string CLASSES_SOURCE = 'classes';

    /**
     * @param list<Collector> $collectors run in order; a later collector may rely on the nodes
     *                                    of an earlier one
     * @param CodeReader $code reads the code the collectors follow calls through, as much of
     *                         the framework with it as they need
     * @param bool $sourceOnly skip the collectors that run project code, and say so in a notice
     */
    public function __construct(
        private ClassIndexer $indexer,
        private array $collectors,
        private CodeReader $code,
        private bool $sourceOnly = false,
    ) {}

    /**
     * The same analysis without running any project code: safe for code you do not trust.
     */
    public function readingSourceOnly(): self
    {
        return new self($this->indexer, $this->collectors, $this->code, sourceOnly: true);
    }

    /**
     * Indexes the classes of the project and reads its code, then runs the collectors in order
     * on one graph. A collector that cannot collect its area at all becomes a warning and the
     * others still run; when reading the source only, a collector that runs project code is
     * skipped with a notice.
     */
    public function analyze(Project $project): AnalysisResult
    {
        $startedAt = hrtime(true);
        $diagnostics = new Diagnostics();
        $classes = $this->indexer->index($project, $diagnostics->scope(self::CLASSES_SOURCE));
        $code = $this->code->read($project, $classes, $diagnostics);
        $context = new AnalysisContext($project, $classes, new Graph(), $diagnostics, $code->calls, $code->events);

        foreach ($this->collectors as $collector) {
            if ($this->sourceOnly && $collector->runsProjectCode()) {
                $diagnostics->notice($collector->name(), "Not collected: collecting {$collector->name()} runs project code, and this analysis reads the source only.");

                continue;
            }

            try {
                $collector->collect($context);
            } catch (CollectorFailed $failure) {
                $diagnostics->warning($collector->name(), $failure->getMessage());
            }
        }

        return new AnalysisResult($project, $context->graph, $diagnostics->all(), (hrtime(true) - $startedAt) / 1e9, $classes, $code->calls);
    }
}
