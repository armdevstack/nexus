<?php

declare(strict_types=1);

use Nexus\Console\Application;
use Nexus\Diagnostics\Diagnostics;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

beforeEach(function (): void {
    $this->project = temporaryProject();
    $this->tools = temporaryDirectory();
    // A PHP that says it loads PCOV and otherwise is the PHP running the tests.
    $this->php = shellScript("{$this->tools}/php", "if [ \"\$1\" = \"-r\" ]; then echo; echo pcov; exit 0; fi\nexec " . escapeshellarg(PHP_BINARY) . ' "$@"');
});

afterEach(function (): void {
    removeDirectory($this->project);
    removeDirectory($this->tools);
});

/**
 * @param array<string, string|bool> $input
 */
function coverage(array $input): CommandTester
{
    $tester = new CommandTester(new Application()->find('coverage'));
    $tester->execute($input, ['decorated' => false, 'capture_stderr_separately' => true]);

    return $tester;
}

it('runs the tests and writes their coverage report into .nexus/coverage', function (): void {
    writeFiles($this->project, ['vendor/bin/pest' => fakeRunner(report: fixturePath('blog/build/coverage-xml'))]);

    $tester = coverage(['path' => $this->project, '--php' => $this->php]);

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and(flatten($tester->getDisplay()))->toContain("Running the tests with Pest and PCOV, on {$this->php}.")
        ->toContain('Tests: 2 passed')
        ->toMatch('/\[OK\] Wrote the coverage report of 6 tests over 12 files to \.nexus\/coverage in \d+\.\d s\./')
        ->and("{$this->project}/.nexus/coverage/index.xml")->toBeFile()
        ->and($tester->getErrorOutput())->toBe('');
});

it('keeps the report of a run in which tests failed and exits with 1', function (): void {
    writeFiles($this->project, ['vendor/bin/phpunit' => fakeRunner(exitCode: 1, report: fixturePath('blog/build/coverage-xml'))]);

    $tester = coverage(['path' => $this->project, '--php' => $this->php]);

    expect($tester->getStatusCode())->toBe(Command::FAILURE)
        ->and(flatten($tester->getErrorOutput()))->toContain('Some tests failed: the runner exited with code 1. The coverage report of the tests that ran, 6 tests over 12 files, is in .nexus/coverage.')
        ->and("{$this->project}/.nexus/coverage/index.xml")->toBeFile();
});

it('explains a run that wrote no report', function (): void {
    writeFiles($this->project, ['vendor/bin/phpunit' => fakeRunner(exitCode: 2)]);

    $tester = coverage(['path' => $this->project, '--php' => $this->php]);

    expect($tester->getStatusCode())->toBe(Command::FAILURE)
        ->and(flatten($tester->getErrorOutput()))->toContain('PHPUnit exited with code 2 without writing a coverage report.');
});

it('explains a project whose dependencies are not installed', function (): void {
    $tester = coverage(['path' => $this->project, '--php' => $this->php]);

    expect($tester->getStatusCode())->toBe(Command::FAILURE)
        ->and(flatten($tester->getErrorOutput()))->toContain('has neither vendor/bin/pest nor vendor/bin/phpunit. Run composer install in the project first.')
        ->and($tester->getDisplay())->toBe('');
});

it('explains a PHP without a coverage driver before running any test', function (): void {
    writeFiles($this->project, ['vendor/bin/phpunit' => fakeRunner(report: fixturePath('blog/build/coverage-xml'))]);
    $php = shellScript("{$this->tools}/php-without-extensions", 'exec ' . escapeshellarg(PHP_BINARY) . ' -n "$@"');

    $tester = coverage(['path' => $this->project, '--php' => $php]);

    expect($tester->getStatusCode())->toBe(Command::FAILURE)
        ->and(flatten($tester->getErrorOutput()))->toContain('has no coverage driver. Install PCOV (pecl install pcov) or Xdebug for it, or choose another PHP with --php.')
        ->and("{$this->project}/.nexus")->not->toBeDirectory();
});

it('shows the terminal control characters the tests print instead of sending them to the terminal', function (): void {
    writeFiles($this->project, ['vendor/bin/phpunit' => "<?php\necho \"\\e]0;owned\\x07\\e[2J\";\nexit(2);\n"]);

    $tester = coverage(['path' => $this->project, '--php' => $this->php]);

    expect($tester->getDisplay())->not->toContain("\e")
        ->toContain("\u{241B}]0;owned\u{2407}\u{241B}[2J");
});

it('writes a real report with PHPUnit and the coverage driver of this PHP', function (): void {
    $project = temporaryDirectory();
    copyDirectory(fixturePath('suite'), $project);
    $nexus = dirname(__DIR__, 2);
    // The fixture's PHPUnit is the one Nexus installs, behind the kind of proxy composer writes.
    writeFiles($project, ['vendor/bin/phpunit' => "<?php\n\n\$_composer_autoload_path = " . var_export("{$nexus}/vendor/autoload.php", true) . ";\n\nrequire " . var_export("{$nexus}/vendor/phpunit/phpunit/phpunit", true) . ";\n"]);

    try {
        $tester = coverage(['path' => $project]);
        $report = services()->coverageReport()->read(services()->projectLoader()->load($project), "{$project}/.nexus/coverage", new Diagnostics()->scope('coverage'));
    } finally {
        removeDirectory($project);
    }

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and(flatten($tester->getDisplay()))->toContain('OK (1 test, 1 assertion)', '[OK] Wrote the coverage report of 1 test over 1 file to .nexus/coverage')
        ->and(array_column($report->testsRunningMethod('App\Invoice', 'total'), 'name'))->toBe(['test_it_adds_up_the_lines'])
        ->and($report->testsRunningMethod('App\Invoice', 'discounted'))->toBe([])
        ->and($report->knowsMethod('App\Invoice', 'discounted'))->toBeTrue();
})->skip(! extension_loaded('pcov') && ! extension_loaded('xdebug'), 'needs PCOV or Xdebug in the PHP running the tests, as CI has');
