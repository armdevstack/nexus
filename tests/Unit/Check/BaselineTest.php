<?php

declare(strict_types=1);

use Nexus\Check\Baseline;
use Nexus\Check\BaselineEntry;
use Nexus\Check\Finding;
use Nexus\Graph\SourceLocation;

function baselineFinding(string $file, int $line, string $subject, string $check = 'nullable-column-property', string $message = 'A message.'): Finding
{
    return new Finding($check, $subject, $message, new SourceLocation($file, $line));
}

/**
 * @param list<BaselineEntry> $entries
 *
 * @return list<string>
 */
function describeEntries(array $entries): array
{
    return array_map(static fn(BaselineEntry $entry): string => "{$entry->file} {$entry->check} {$entry->subject} x{$entry->count}", $entries);
}

it('accepts each finding as often as it occurs, sorted by file, check and subject', function (): void {
    $baseline = Baseline::of([
        baselineFinding('app/Models/Post.php', 9, 'posts.title App\Models\Post $title'),
        baselineFinding('app/Models/Post.php', 12, 'posts.title App\Models\Post $title'),
        baselineFinding('app/Models/Author.php', 7, 'authors.bio App\Models\Author bio', 'dropped-column-fillable'),
        baselineFinding('app/Models/Author.php', 5, 'authors.bio App\Models\Author $bio'),
    ]);

    expect(describeEntries($baseline->entries))->toBe([
        'app/Models/Author.php dropped-column-fillable authors.bio App\Models\Author bio x1',
        'app/Models/Author.php nullable-column-property authors.bio App\Models\Author $bio x1',
        'app/Models/Post.php nullable-column-property posts.title App\Models\Post $title x2',
    ]);
});

it('merges the entries of the same findings and adds up their counts', function (): void {
    $baseline = Baseline::withEntries([
        new BaselineEntry('nullable-column-property', 'app/Models/Post.php', 'posts.title App\Models\Post $title', 2),
        new BaselineEntry('nullable-column-property', 'app/Models/Post.php', 'posts.title App\Models\Post $title', 3),
    ]);

    expect(describeEntries($baseline->entries))->toBe(['app/Models/Post.php nullable-column-property posts.title App\Models\Post $title x5']);
});

it('knows an accepted finding again on another line and in other words, and only as often as accepted', function (): void {
    $baseline = Baseline::withEntries([
        new BaselineEntry('nullable-column-property', 'app/Models/Post.php', 'posts.title App\Models\Post $title', 2),
    ]);

    $match = $baseline->match([
        baselineFinding('app/Models/Post.php', 30, 'posts.title App\Models\Post $title', message: 'Worded anew.'),
        baselineFinding('app/Models/Post.php', 31, 'posts.title App\Models\Post $title'),
        baselineFinding('app/Models/Post.php', 32, 'posts.title App\Models\Post $title'),
    ]);

    expect($match->accepted)->toBe(2)
        ->and(array_map(static fn(Finding $finding): int => $finding->location->line, $match->findings))->toBe([32])
        ->and($match->resolved)->toBe([]);
});

it('takes a finding of another check, file or subject for a new one', function (string $file, string $check, string $subject): void {
    $baseline = Baseline::withEntries([new BaselineEntry('nullable-column-property', 'app/Models/Post.php', 'posts.title App\Models\Post $title')]);

    $match = $baseline->match([baselineFinding($file, 9, $subject, $check)]);

    expect($match->accepted)->toBe(0)
        ->and($match->findings)->toHaveCount(1)
        ->and(describeEntries($match->resolved))->toBe(['app/Models/Post.php nullable-column-property posts.title App\Models\Post $title x1']);
})->with([
    'another check' => ['app/Models/Post.php', 'nullable-column-accessor', 'posts.title App\Models\Post $title'],
    'another file' => ['app/Models/Article.php', 'nullable-column-property', 'posts.title App\Models\Post $title'],
    'another subject' => ['app/Models/Post.php', 'nullable-column-property', 'posts.summary App\Models\Post $summary'],
]);

it('tells which accepted findings the checks no longer find, and how many of them', function (): void {
    $baseline = Baseline::withEntries([
        new BaselineEntry('nullable-column-property', 'app/Models/Post.php', 'posts.title App\Models\Post $title', 3),
        new BaselineEntry('dropped-column-fillable', 'app/Models/Author.php', 'authors.bio App\Models\Author bio'),
    ]);

    $match = $baseline->match([baselineFinding('app/Models/Post.php', 9, 'posts.title App\Models\Post $title')]);

    expect($match->accepted)->toBe(1)
        ->and($match->findings)->toBe([])
        ->and(describeEntries($match->resolved))->toBe([
            'app/Models/Author.php dropped-column-fillable authors.bio App\Models\Author bio x1',
            'app/Models/Post.php nullable-column-property posts.title App\Models\Post $title x2',
        ]);
});

it('fails a result on a finding, and on an accepted finding that is gone only when asked to', function (): void {
    $result = services()->checker()->check(services()->checkAnalyzer()->analyze(services()->projectLoader()->load(fixturePath('library'))));
    $stale = Baseline::withEntries([...Baseline::of($result->findings)->entries, new BaselineEntry('nullable-column-accessor', 'app/Models/Book.php', 'books.title App\Models\Book::title()')]);

    expect($result->failed())->toBeTrue()
        ->and($result->withBaseline(Baseline::of($result->findings))->failed())->toBeFalse()
        ->and($result->withBaseline($stale)->failed())->toBeFalse()
        ->and($result->withBaseline($stale, failOnResolved: true)->failed())->toBeTrue()
        ->and($result->withBaseline(Baseline::of($result->findings), failOnResolved: true)->failed())->toBeFalse();
});

it('leaves the accepted findings out of a result and keeps the rest of it', function (): void {
    $result = services()->checker()->check(services()->checkAnalyzer()->analyze(services()->projectLoader()->load(fixturePath('library'))));
    $accepted = array_slice($result->findings, 0, 3);

    $baselined = $result->withBaseline(Baseline::of($accepted));

    expect($baselined->findings)->toBe(array_slice($result->findings, 3))
        ->and($baselined->accepted)->toBe(3)
        ->and($baselined->resolved)->toBe([])
        ->and($baselined->checkDiagnostics())->toBe($result->checkDiagnostics())
        ->and($baselined->durationSeconds)->toBe($result->durationSeconds);
});
