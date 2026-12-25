<?php

declare(strict_types=1);

namespace Nexus\Impact;

use Closure;
use Nexus\Analysis\AnalysisResult;
use Nexus\Coverage\CoverageReport;
use Nexus\Coverage\UnreadableCoverage;
use Nexus\Diagnostics\Diagnostics;

/**
 * Measures what changes can affect in an analysed project: those made since a base revision,
 * or those named before they are made.
 */
final readonly class ImpactAnalyzer
{
    /**
     * Takes the changes from `$source`, places them with `$locator`, follows them with
     * `$propagator`, and picks the tests with `$selector` from the report `$coverage` reads.
     *
     * @param CastedModelsReader $castedModels reads the casts of the models once for the run
     * @param ConfigReadersReader $configReaders reads once which methods read config, for a run
     *                                           that changes a config value
     * @param ViewsReader $views reads once the views and the methods that render them, for a
     *                           run that changes a view or code a component runs
     * @param ComponentsReader $components reads once the code Laravel runs of each component,
     *                                     for a run that changes code
     * @param ViewCallsReader $viewCalls reads once the methods the views call and the code each
     *                                   may run, for a run that changes code
     */
    public function __construct(
        private ChangeSource $source,
        private ChangeLocator $locator,
        private Propagator $propagator,
        private CoverageReport $coverage,
        private TestSelector $selector,
        private CastedModelsReader $castedModels,
        private ConfigReadersReader $configReaders,
        private ViewsReader $views,
        private ComponentsReader $components,
        private ViewCallsReader $viewCalls,
    ) {}

    /**
     * The impact of the changes since the base revision.
     *
     * @param string|null $coverage the directory of a coverage report of the tests, written
     *                              before the change, to pick the tests that ran the changed code
     *
     * @throws ChangesUnavailable
     * @throws UnreadableCoverage
     */
    public function analyze(AnalysisResult $analysis, string $base, ?string $coverage = null): ImpactResult
    {
        return $this->impact(
            $analysis,
            $base,
            fn(): ChangeSet => $this->locator->locate($analysis->project, $this->source->changes($analysis->project, $base), $analysis->classes, $analysis->graph),
            $coverage,
        );
    }

    /**
     * The impact of changes placed already, such as those {@see NamedChanges} places before
     * they are made.
     *
     * @param string|null $coverage as {@see analyze()} takes it
     *
     * @throws UnreadableCoverage
     */
    public function of(AnalysisResult $analysis, ChangeSet $changes, ?string $coverage = null): ImpactResult
    {
        return $this->impact($analysis, null, static fn(): ChangeSet => $changes, $coverage);
    }

    /**
     * @param string|null $base the revision the changes are measured from; null for changes
     *                          that were named
     * @param Closure(): ChangeSet $placed gives the changes, once the coverage report is read
     *
     * @throws ChangesUnavailable
     * @throws UnreadableCoverage
     */
    private function impact(AnalysisResult $analysis, ?string $base, Closure $placed, ?string $coverage): ImpactResult
    {
        $startedAt = hrtime(true);
        $diagnostics = new Diagnostics();
        $report = $coverage === null ? null : $this->coverage->read($analysis->project, $coverage, $diagnostics->scope('coverage'));
        $changes = $placed();
        $calls = $analysis->calls;
        $components = $changes->code === [] ? new Components() : $this->components->read($analysis->classes, $calls);
        $viewCalls = $changes->code === [] ? new ViewCalls() : $this->viewCalls->read($analysis->project, $analysis->classes, $calls, $diagnostics->scope('views'));
        $facts = new ProjectFacts(
            $calls,
            $this->castedModels->read($analysis->graph, $analysis->classes, $analysis->project, $diagnostics->scope('casts')),
            $changes->config === [] ? new ConfigReaders() : $this->configReaders->read($analysis->classes, $analysis->project, $diagnostics->scope('config')),
            $this->rendersChanges($changes, $components, $viewCalls, $analysis) ? $this->views->read($analysis->classes, $analysis->project, $calls, $diagnostics->scope('views'), $changes->views) : new Views(),
            $components,
            $viewCalls,
        );
        $affected = $this->propagator->propagate($changes, $analysis->graph, $analysis->classes, $facts);
        $tests = $report === null ? null : $this->selector->select($analysis, $changes, $affected, $report, $facts);

        return new ImpactResult($analysis, $base, $changes, $affected, $analysis->durationSeconds + (hrtime(true) - $startedAt) / 1e9, $tests, $diagnostics->all());
    }

    /**
     * Whether a change alters how a view renders, which needs the views read: a view changed,
     * or code a component or the PHP of a view runs as the view renders.
     */
    private function rendersChanges(ChangeSet $changes, Components $components, ViewCalls $viewCalls, AnalysisResult $analysis): bool
    {
        $code = new CodeChanges($changes->code);

        return $changes->views !== [] || $components->changedBy($code, $analysis->classes) !== [] || $viewCalls->changedBy($code, $analysis->classes) !== [];
    }
}
