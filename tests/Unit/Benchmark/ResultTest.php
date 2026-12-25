<?php

declare(strict_types=1);

use Nexus\Benchmark\Agreement;
use Nexus\Benchmark\CommitResult;
use Nexus\Benchmark\ProjectResult;
use Nexus\Benchmark\UntracedArea;

it('measures agreement as precision and recall, and counts nothing found as full agreement', function (): void {
    $agreement = Agreement::between(['a::x' => true, 'a::y' => true, 'b::z' => true], ['a::x' => true, 'a::y' => true, 'c::w' => true]);

    expect([$agreement->both, $agreement->onlyNexus, $agreement->onlyOracle])->toBe([2, ['b::z'], ['c::w']])
        ->and($agreement->precision())->toBe(2 / 3)
        ->and($agreement->recall())->toBe(2 / 3)
        ->and($agreement->isComplete())->toBeFalse()
        ->and(new Agreement()->precision())->toBe(1.0)
        ->and($agreement->plus(new Agreement(3))->both)->toBe(5);
});

it('sums up the measured commits by nearest-rank percentiles, and keeps failures apart', function (): void {
    $project = new ProjectResult('blog', 'abc', [
        new CommitResult('c5', affectedActions: 9, phpFiles: 4, cosmetic: 1),
        new CommitResult('c4', affectedActions: 1, phpFiles: 2),
        CommitResult::failed('c3', 'TypeError: broken'),
        new CommitResult('c2', affectedActions: 4, phpFiles: 2, cosmetic: 1),
        new CommitResult('c1', affectedActions: 2, phpFiles: 2),
    ], 1024);
    $affected = static fn(CommitResult $commit): int => $commit->affectedActions;

    expect(array_map(static fn(CommitResult $commit): string => $commit->commit, $project->failed()))->toBe(['c3'])
        ->and(count($project->measured()))->toBe(4)
        ->and($project->percentile($affected, 50))->toBe(2.0)
        ->and($project->percentile($affected, 90))->toBe(9.0)
        ->and($project->share(static fn(CommitResult $commit): int => $commit->cosmetic, static fn(CommitResult $commit): int => $commit->phpFiles))->toBe(0.2)
        ->and($project->agrees())->toBeFalse();
});

it('lists what only one of Nexus and the oracle found', function (): void {
    $commit = new CommitResult(
        'c1',
        methods: Agreement::between(['app\\invoice::total' => true], ['app\\invoice::lines' => true]),
        bodies: Agreement::between([], ['app\\invoice' => true]),
    );

    expect($commit->disagreements())->toBe([
        'method only Nexus found: app\\invoice::total',
        'method only the oracle found: app\\invoice::lines',
        'body only the oracle found: app\\invoice',
    ])->and($commit->agrees())->toBeFalse();
});

it('counts the PHP files Nexus could not trace by where they sit', function (): void {
    expect(UntracedArea::count([
        'tests/Feature/PostTest.php',
        'resources/views/posts/index.blade.php',
        'lang/en/posts.php',
        'resources/lang/hy/posts.php',
        'routes/web.php',
        'config/app.php',
        'app/helpers.php',
        'README.md',
    ]))->toBe(['tests' => 1, 'views' => 1, 'translations' => 2, 'routes and config' => 2, 'other' => 1]);
});
