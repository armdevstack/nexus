<?php

declare(strict_types=1);

use Nexus\Coverage\CoverageNotRecorded;
use Nexus\Coverage\RecordedCoverage;
use Nexus\Project\CoverageDriver;
use Nexus\Project\InvalidProject;
use Nexus\Project\Project;
use Nexus\Project\TestRunner;

beforeEach(function (): void {
    $this->root = temporaryProject();
    $this->project = new Project($this->root, '12.0.0', []);
    $this->printed = '';
    $this->output = function (string $text): void {
        $this->printed .= $text;
    };
});

afterEach(function (): void {
    removeDirectory($this->root);
});

it('writes the report of a run of the tests into .nexus/coverage', function (): void {
    writeFiles($this->root, ['vendor/bin/phpunit' => fakeRunner(report: fixturePath('blog/build/coverage-xml'))]);

    $recorded = services()->coverageRecorder()->record($this->project, TestRunner::PhpUnit, CoverageDriver::Pcov, $this->output);

    expect($recorded)->toEqual(new RecordedCoverage("{$this->root}/.nexus/coverage", 0, 6, 12))
        ->and($recorded->passed())->toBeTrue()
        ->and("{$this->root}/.nexus/coverage/index.xml")->toBeFile()
        ->and("{$this->root}/.nexus/coverage.partial")->not->toBeDirectory()
        ->and($this->printed)->toContain('Tests: 2 passed');
});

it('keeps the report of a run in which tests failed', function (): void {
    writeFiles($this->root, [
        '.nexus/coverage/index.xml' => 'the last report',
        'vendor/bin/phpunit' => fakeRunner(exitCode: 1, report: fixturePath('blog/build/coverage-xml')),
    ]);

    $recorded = services()->coverageRecorder()->record($this->project, TestRunner::PhpUnit, CoverageDriver::Pcov, $this->output);

    expect($recorded->passed())->toBeFalse()
        ->and($recorded->exitCode)->toBe(1)
        ->and(file_get_contents("{$this->root}/.nexus/coverage/index.xml"))->toContain('<phpunit');
});

it('keeps the last report when a run writes none', function (): void {
    writeFiles($this->root, [
        '.nexus/coverage/index.xml' => 'the last report',
        'vendor/bin/pest' => fakeRunner(exitCode: 255),
    ]);

    expect(fn(): RecordedCoverage => services()->coverageRecorder()->record($this->project, TestRunner::Pest, CoverageDriver::Pcov, $this->output))
        ->toThrow(CoverageNotRecorded::class, 'Pest exited with code 255 without writing a coverage report. Its output says why; phpunit.xml must also name the code to cover in a <source> element.')
        ->and(file_get_contents("{$this->root}/.nexus/coverage/index.xml"))->toBe('the last report')
        ->and("{$this->root}/.nexus/coverage.partial")->not->toBeDirectory();
});

it('keeps the last report when a run writes one Nexus cannot read', function (): void {
    $broken = temporaryDirectory();
    writeFiles($broken, ['index.xml' => '<phpunit xmlns="https://schema.phpunit.de/coverage/1.0"><project/></phpunit>']);
    writeFiles($this->root, [
        '.nexus/coverage/index.xml' => 'the last report',
        'vendor/bin/phpunit' => fakeRunner(report: $broken),
    ]);

    try {
        expect(fn(): RecordedCoverage => services()->coverageRecorder()->record($this->project, TestRunner::PhpUnit, CoverageDriver::Pcov, $this->output))
            ->toThrow(CoverageNotRecorded::class, 'PHPUnit wrote a coverage report Nexus cannot read: ')
            ->and(file_get_contents("{$this->root}/.nexus/coverage/index.xml"))->toBe('the last report')
            ->and("{$this->root}/.nexus/coverage.partial")->not->toBeDirectory();
    } finally {
        removeDirectory($broken);
    }
});

it('refuses to write the report through a .nexus link that leads elsewhere', function (): void {
    $elsewhere = temporaryDirectory();
    symlink($elsewhere, "{$this->root}/.nexus");
    writeFiles($this->root, ['vendor/bin/phpunit' => fakeRunner(report: fixturePath('blog/build/coverage-xml'))]);

    try {
        expect(fn(): RecordedCoverage => services()->coverageRecorder()->record($this->project, TestRunner::PhpUnit, CoverageDriver::Pcov, $this->output))
            ->toThrow(InvalidProject::class, '.nexus is a symbolic link')
            ->and(glob("{$elsewhere}/*"))->toBe([]);
    } finally {
        removeDirectory($elsewhere);
    }
});

it('finds the report it wrote last, for impact to read', function (): void {
    $recorder = services()->coverageRecorder();
    $before = $recorder->lastReport($this->project);
    writeFiles($this->root, ['vendor/bin/phpunit' => fakeRunner(report: fixturePath('blog/build/coverage-xml'))]);
    $recorder->record($this->project, TestRunner::PhpUnit, CoverageDriver::Pcov, $this->output);

    expect($before)->toBeNull()
        ->and($recorder->lastReport($this->project))->toBe("{$this->root}/.nexus/coverage");
});

it('reads no report through a .nexus link that leads elsewhere', function (): void {
    $elsewhere = temporaryDirectory();
    writeFiles($elsewhere, ['coverage/index.xml' => '<phpunit/>']);
    symlink($elsewhere, "{$this->root}/.nexus");

    try {
        expect(services()->coverageRecorder()->lastReport($this->project))->toBeNull();
    } finally {
        removeDirectory($elsewhere);
    }
});
