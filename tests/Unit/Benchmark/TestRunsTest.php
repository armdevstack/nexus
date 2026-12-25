<?php

declare(strict_types=1);

use Nexus\Benchmark\BacktestFailed;
use Nexus\Benchmark\JUnitLog;
use Nexus\Benchmark\TestRun;
use Nexus\Benchmark\TestRuns;
use Nexus\Project\BoundedCommand;
use Nexus\Project\CoverageDriver;
use Nexus\Project\Directories;

beforeEach(function (): void {
    $this->project = temporaryProject();
    $this->work = temporaryDirectory();
    $this->runs = new TestRuns(services()->testSuite(), new BoundedCommand(timeoutSeconds: 30.0), new JUnitLog(), new Directories());
});

afterEach(function (): void {
    removeDirectory($this->project);
    removeDirectory($this->work);
});

/**
 * A runner for vendor/bin that writes a JUnit log of one passing test into its --log-junit,
 * an index into its --coverage-xml when it has one, its arguments and the coverage mode of
 * Xdebug into ran.txt, and exits with the code given.
 */
function loggingRunner(int $exitCode = 0, bool $writesLog = true): string
{
    $log = var_export($writesLog ? '<testsuites><testsuite name="Tests\Unit\PostTest" file="tests/Unit/PostTest.php"><testcase name="test_title" class="Tests\Unit\PostTest"/></testsuite></testsuites>' : null, true);

    return <<<PHP
        <?php

        \$log = {$log};

        foreach (\$argv as \$argument) {
            if (\$log !== null && str_starts_with(\$argument, '--log-junit=')) {
                file_put_contents(substr(\$argument, 12), \$log);
            }

            if (str_starts_with(\$argument, '--coverage-xml=')) {
                mkdir(substr(\$argument, 15));
                file_put_contents(substr(\$argument, 15) . '/index.xml', '<coverage/>');
            }
        }

        file_put_contents('ran.txt', implode(' ', array_slice(\$argv, 1)) . "\\nXDEBUG_MODE=" . getenv('XDEBUG_MODE'));
        fwrite(STDERR, "PHP Fatal error: Class \\"App\\\\Post\\" not found\\n");
        exit({$exitCode});

        PHP;
}

it('runs every test with coverage and reads how each ended', function (): void {
    writeFiles($this->project, ['vendor/bin/phpunit' => loggingRunner(exitCode: 1)]);
    writeFiles($this->work, ['coverage/stale.xml' => '<coverage/>']);

    $run = $this->runs->withCoverage(services()->projectLoader()->load($this->project), CoverageDriver::Xdebug, "{$this->work}/junit.xml", "{$this->work}/coverage");

    expect(describeTests($run))->toBe(['Tests\Unit\PostTest::test_title | tests/Unit/PostTest.php | passed'])
        ->and(file_get_contents("{$this->project}/ran.txt"))->toBe("--colors=never --log-junit={$this->work}/junit.xml --coverage-xml={$this->work}/coverage\nXDEBUG_MODE=coverage")
        ->and("{$this->work}/coverage/index.xml")->toBeFile()
        ->and("{$this->work}/coverage/stale.xml")->not->toBeFile();
});

it('runs every test without coverage, with Xdebug off, into a log directory it creates', function (): void {
    writeFiles($this->project, ['vendor/bin/pest' => loggingRunner()]);

    $run = $this->runs->withoutCoverage(services()->projectLoader()->load($this->project), "{$this->work}/logs/junit.xml");

    expect(describeTests($run))->toBe(['Tests\Unit\PostTest::test_title | tests/Unit/PostTest.php | passed'])
        ->and(file_get_contents("{$this->project}/ran.txt"))->toBe("--colors=never --log-junit={$this->work}/logs/junit.xml\nXDEBUG_MODE=off");
});

it('explains a run that wrote no log, and never reads the log of an earlier run', function (): void {
    writeFiles($this->project, ['vendor/bin/phpunit' => loggingRunner(exitCode: 255, writesLog: false)]);
    writeFiles($this->work, ['junit.xml' => '<testsuites/>']);

    expect(fn(): TestRun => $this->runs->withoutCoverage(services()->projectLoader()->load($this->project), "{$this->work}/junit.xml"))
        ->toThrow(BacktestFailed::class, 'PHPUnit wrote no JUnit log; it exited with code 255: PHP Fatal error: Class "App\Post" not found');
});
