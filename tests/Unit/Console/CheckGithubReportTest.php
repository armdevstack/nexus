<?php

declare(strict_types=1);

use Nexus\Check\Baseline;
use Nexus\Check\BaselineEntry;
use Nexus\Check\CheckResult;
use Nexus\Console\Report\CheckGithubReport;
use Nexus\Console\Report\CheckWording;
use Nexus\Console\Report\GithubPaths;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * @return list<string> the lines of the GitHub report of the result, run in the directory
 */
function githubReport(CheckResult $result, string $workingDirectory): array
{
    $output = new BufferedOutput();
    new CheckGithubReport(new GithubPaths($workingDirectory), new CheckWording())->render($result, new SymfonyStyle(new ArrayInput([]), $output));

    return explode("\n", rtrim($output->fetch(), "\n"));
}

function libraryCheck(): CheckResult
{
    return services()->checker()->check(services()->checkAnalyzer()->analyze(services()->projectLoader()->load(fixturePath('library'))));
}

it('names the files from the directory Nexus runs in, the root of the repository in a workflow', function (string $directory, string $prefix): void {
    $lines = githubReport(libraryCheck(), str_replace('<fixtures>', dirname(fixturePath('library')), $directory));
    $prefix = str_replace('<library>', ltrim(fixturePath('library'), '/'), $prefix);

    expect($lines[6])->toBe(
        "::error file={$prefix}app/Models/Book.php,line=25,title=nullable-column-accessor::books.isbn is nullable, but the accessor App\\Models\\Book::isbn() takes it as string: "
        . "reading the attribute where the column is NULL throws a TypeError.%0ABecause of {$prefix}database/migrations/2025_02_01_000000_make_isbn_optional.php:12",
    );
})->with([
    'the project' => ['<fixtures>/library', ''],
    'a directory above it' => ['<fixtures>', 'library/'],
    'the root of the file system' => ['/', '<library>/'],
]);

it('names a file by its full path when the project is not inside the directory Nexus runs in', function (): void {
    $directory = temporaryDirectory();

    try {
        expect(githubReport(libraryCheck(), $directory)[0])->toStartWith('::error file=' . fixturePath('library') . '/app/Http/Resources/AuthorResource.php,line=9,');
    } finally {
        removeDirectory($directory);
    }
});

it('lists each finding as an error, then what the checks could not check, then the summary', function (): void {
    $lines = githubReport(libraryCheck(), fixturePath('library'));

    expect($lines)->toHaveCount(11)
        ->and(array_map(static fn(string $line): string => strstr($line, ' ', true) ?: $line, array_slice($lines, 0, 10)))->toBe([...array_fill(0, 9, '::error'), '::notice'])
        ->and($lines[9])->toStartWith('::notice file=app/Models/Book.php,line=30,title=nullable-column-accessor%3A not checked::books.subtitle is not checked.')
        ->and($lines[10])->toMatch('/^9 findings in 3 models and 1 API resource\. Checked in \d+\.\d\d s\.$/');
});

it('tells about a finding of the baseline that is gone, as an error when it fails the run', function (): void {
    $result = libraryCheck();
    $baseline = Baseline::withEntries([...Baseline::of($result->findings)->entries, new BaselineEntry('nullable-column-accessor', 'app/Models/Book.php', 'books.title App\Models\Book::title()', 2)]);
    $expected = 'file=app/Models/Book.php,title=nullable-column-accessor%3A resolved since the baseline::books.title App\Models\Book::title() (2 times) is no longer found. '
        . 'The baseline still accepts them: generate it again with --generate-baseline to take them out.';

    expect(githubReport($result->withBaseline($baseline), fixturePath('library'))[0])->toBe("::notice {$expected}")
        ->and(githubReport($result->withBaseline($baseline, failOnResolved: true), fixturePath('library'))[0])->toBe("::error {$expected}");
});
