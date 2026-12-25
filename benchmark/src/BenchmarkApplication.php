<?php

declare(strict_types=1);

namespace Nexus\Benchmark;

use Nexus\Console\Application;
use Symfony\Component\Console\Application as SymfonyApplication;

/**
 * The console application behind `benchmark/backtest` and `benchmark/test-backtest`, and the
 * composer scripts of the same names. Each script runs one command without naming it, so the
 * arguments go straight to {@see BacktestCommand} or {@see TestBacktestCommand}.
 */
final class BenchmarkApplication extends SymfonyApplication
{
    /**
     * Registers both commands, built from the services given, and the one named as the command
     * that runs when none is named.
     *
     * @param string $command `backtest` or `test-backtest`
     */
    public function __construct(BenchmarkServices $services = new BenchmarkServices(), string $command = 'backtest')
    {
        parent::__construct(Application::NAME . ' backtest', Application::VERSION);

        $this->addCommand(new BacktestCommand($services->backtest(), Application::VERSION));
        $this->addCommand(new TestBacktestCommand($services->testBacktest(), Application::VERSION));
        $this->setDefaultCommand($command, isSingleCommand: true);
    }
}
