<?php

declare(strict_types=1);

namespace Nexus\Benchmark;

use Nexus\Analysis\Analyzer;
use Nexus\Php\PhpFileParser;
use Nexus\Project\BoundedCommand;
use Nexus\Project\Directories;
use Nexus\Services;

/**
 * The composition root of the backtests: the replay of the placement, which analyses projects
 * without running their code, and the replay of the tests, which runs them.
 */
final readonly class BenchmarkServices
{
    private const float GIT_TIMEOUT_SECONDS = 120.0;

    private const float COMPOSER_TIMEOUT_SECONDS = 1800.0;

    private const float TESTS_TIMEOUT_SECONDS = 7200.0;

    /**
     * Built on the composition root of Nexus, whose services the backtests measure.
     */
    public function __construct(
        private Services $services = new Services(),
    ) {}

    /**
     * The replay of project history that measures `nexus impact` against the oracle. Its
     * analyzer never runs project code.
     */
    public function backtest(): Backtest
    {
        return new Backtest($this->services->projectLoader(), $this->analyzer(), $this->services->impactAnalyzer(), new Oracle(), new BoundedCommand(self::GIT_TIMEOUT_SECONDS));
    }

    /**
     * The replay of project history against the project's tests, which checks that the
     * command `impact` prints runs the tests each change broke. It runs the project's tests
     * and composer; the analysis it measures reads the source as {@see backtest()} does.
     */
    public function testBacktest(): TestBacktest
    {
        return new TestBacktest(
            $this->services->projectLoader(),
            $this->analyzer(),
            $this->services->impactAnalyzer(),
            $this->services->testSuite(),
            new Dependencies(new BoundedCommand(self::COMPOSER_TIMEOUT_SECONDS), new Directories()),
            new TestRuns($this->services->testSuite(), new BoundedCommand(self::TESTS_TIMEOUT_SECONDS), new JUnitLog(), new Directories()),
            new Directories(),
            new BoundedCommand(self::GIT_TIMEOUT_SECONDS),
        );
    }

    /**
     * The analysis of the backtests, which never runs project code: every public method of a
     * concrete controller stands in for a route action, through {@see ControllerActions}.
     */
    private function analyzer(): Analyzer
    {
        return new Analyzer($this->services->classIndexer(), [
            $this->services->migrationCollector(),
            $this->services->modelCollector(),
            new ControllerActions(new PhpFileParser()),
            $this->services->actionCollector(),
        ], $this->services->codeReader());
    }
}
