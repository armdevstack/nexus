<?php

declare(strict_types=1);

use Nexus\Analysis\AnalysisResult;
use Nexus\Api\ContractComparison;
use Nexus\Console\Report\ContractChangesGithubReport;
use Nexus\Console\Report\ContractChangesReport;
use Nexus\Console\Report\ContractChangesTextReport;
use Nexus\Console\Report\ContractChangeWording;
use Nexus\Console\Report\GithubPaths;
use Nexus\Diagnostics\Diagnostic;
use Nexus\Diagnostics\Severity;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * A comparison without changes whose analyses, of the project and of the base, each
 * warned of a file Nexus could not parse.
 */
function warnedComparison(): ContractComparison
{
    $analysis = services()->checkAnalyzer()->analyze(services()->projectLoader()->load(fixturePath('library')));
    $warned = new AnalysisResult(
        $analysis->project,
        $analysis->graph,
        [new Diagnostic(Severity::Warning, 'classes', 'app/Broken.php cannot be parsed.')],
        $analysis->durationSeconds,
        $analysis->classes,
        $analysis->calls,
    );

    return new ContractComparison($warned, "main\n::error::x", 'c0ffee', [new Diagnostic(Severity::Warning, 'classes', 'app/Old.php cannot be parsed.')], []);
}

function renderedChanges(ContractChangesReport $report, ContractComparison $comparison): string
{
    $output = new BufferedOutput();
    $report->render($comparison, new SymfonyStyle(new ArrayInput([]), $output));

    return $output->fetch();
}

it('warns of what neither analysis could read, those of the base named so', function (): void {
    expect(flatten(renderedChanges(new ContractChangesTextReport('1.0.0', new ContractChangeWording()), warnedComparison())))
        ->toContain('[WARNING] classes: app/Broken.php cannot be parsed.')
        ->toContain('[WARNING] At main␤::error::x, classes: app/Old.php cannot be parsed.')
        ->toContain('[OK] The JSON of the API resources is the same as at main␤::error::x.');
});

it('annotates what neither analysis could read, and keeps the base on the line of the summary', function (): void {
    expect(explode("\n", rtrim(renderedChanges(new ContractChangesGithubReport(new GithubPaths('.'), new ContractChangeWording()), warnedComparison()), "\n")))->toBe([
        '::warning title=classes::app/Broken.php cannot be parsed.',
        '::warning title=At main%0A%3A%3Aerror%3A%3Ax%2C classes::app/Old.php cannot be parsed.',
        'The JSON of the API resources is the same as at main␤::error::x.',
    ]);
});
