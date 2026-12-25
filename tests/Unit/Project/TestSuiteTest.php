<?php

declare(strict_types=1);

use Nexus\Project\BoundedCommand;
use Nexus\Project\CoverageDriver;
use Nexus\Project\Project;
use Nexus\Project\TestRunFailed;
use Nexus\Project\TestRunner;
use Nexus\Project\TestSuite;

beforeEach(function (): void {
    $this->root = temporaryProject();
    $this->suite = new TestSuite(new BoundedCommand(timeoutSeconds: 10.0));
});

afterEach(function (): void {
    removeDirectory($this->root);
});

/**
 * The project in the directory, whose code runs with the given PHP binary.
 */
function projectWithPhp(string $root, string $phpBinary = PHP_BINARY): Project
{
    return new Project($root, '12.0.0', [], phpBinary: $phpBinary);
}

it('runs the tests with Pest when the project has it, and with PHPUnit otherwise', function (): void {
    writeFiles($this->root, ['vendor/bin/phpunit' => fakeRunner()]);
    $phpUnit = $this->suite->runner(projectWithPhp($this->root));
    writeFiles($this->root, ['vendor/bin/pest' => fakeRunner()]);

    expect($phpUnit)->toBe(TestRunner::PhpUnit)
        ->and($this->suite->runner(projectWithPhp($this->root)))->toBe(TestRunner::Pest);
});

it('refuses a project that has no test runner installed', function (): void {
    expect(fn(): TestRunner => $this->suite->runner(projectWithPhp($this->root)))
        ->toThrow(TestRunFailed::class, "{$this->root} has neither vendor/bin/pest nor vendor/bin/phpunit. Run composer install in the project first.");
});

it('reads the coverage driver the PHP of the project loads, after any startup warning', function (): void {
    $php = shellScript("{$this->root}/php", "echo 'Warning: Module \"intl\" is already loaded'\necho\necho xdebug");

    expect($this->suite->driver(projectWithPhp($this->root, $php)))->toBe(CoverageDriver::Xdebug);
});

it('refuses a PHP that loads no coverage driver', function (): void {
    $php = shellScript("{$this->root}/php", 'exec ' . escapeshellarg(PHP_BINARY) . ' -n "$@"');

    expect(fn(): CoverageDriver => $this->suite->driver(projectWithPhp($this->root, $php)))
        ->toThrow(TestRunFailed::class, "{$php} has no coverage driver. Install PCOV (pecl install pcov) or Xdebug for it, or choose another PHP with --php.");
});

it('says why a PHP cannot be asked for its coverage driver', function (): void {
    $php = shellScript("{$this->root}/php", "echo 'cannot load libicu' >&2\nexit 3");

    expect(fn(): CoverageDriver => $this->suite->driver(projectWithPhp($this->root, $php)))
        ->toThrow(TestRunFailed::class, "{$php} could not say which coverage driver it loads: cannot load libicu");
});

it('has PCOV record the whole project but its vendor directory', function (): void {
    writeFiles($this->root, ['vendor/bin/phpunit' => fakeRunner(report: fixturePath('blog/build/coverage-xml'))]);
    $php = shellScript("{$this->root}/php", 'printf "%s\n" "$@" > ' . escapeshellarg("{$this->root}/arguments") . "\nexec " . escapeshellarg(PHP_BINARY) . ' "$@"');
    $report = "{$this->root}/.nexus/coverage.new";
    $printed = '';

    $exitCode = $this->suite->run(projectWithPhp($this->root, $php), TestRunner::PhpUnit, CoverageDriver::Pcov, $report, function (string $text) use (&$printed): void {
        $printed .= $text;
    });

    expect($exitCode)->toBe(0)
        ->and(file("{$this->root}/arguments", FILE_IGNORE_NEW_LINES))->toBe([
            '-d', 'pcov.enabled=1',
            '-d', "pcov.directory={$this->root}",
            '-d', 'pcov.exclude=~^' . preg_quote("{$this->root}/vendor/", '~') . '~',
            'vendor/bin/phpunit', '--colors=never', "--coverage-xml={$report}",
        ])
        ->and("{$report}/index.xml")->toBeFile()
        ->and($printed)->toBe("XDEBUG_MODE=\nTests: 2 passed\n");
});

it('runs Xdebug in its coverage mode and returns the exit code of a failing run', function (): void {
    writeFiles($this->root, ['vendor/bin/pest' => fakeRunner(exitCode: 1)]);
    $printed = '';

    $exitCode = $this->suite->run(projectWithPhp($this->root), TestRunner::Pest, CoverageDriver::Xdebug, "{$this->root}/report", function (string $text) use (&$printed): void {
        $printed .= $text;
    });

    expect($exitCode)->toBe(1)
        ->and($printed)->toStartWith("XDEBUG_MODE=coverage\n");
});
