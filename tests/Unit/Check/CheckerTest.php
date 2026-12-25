<?php

declare(strict_types=1);

use Nexus\Check\Finding;
use Nexus\Diagnostics\Diagnostic;
use Nexus\Project\PathPatterns;

it('names the checks it runs, in order', function (): void {
    expect(services()->checker()->names())->toBe([
        'nullable-column-accessor',
        'nullable-column-property',
        'dropped-column-fillable',
        'dropped-column-default',
        'renamed-column-cast',
        'missing-timestamp-column',
        'missing-soft-delete-column',
        'missing-relation-key-column',
        'dropped-column-resource',
    ]);
});

it('runs every check but the skipped ones, which find and note nothing', function (): void {
    $checker = services()->checker()->skipping(['nullable-column-accessor', 'missing-timestamp-column']);
    $result = $checker->check(services()->checkAnalyzer()->analyze(services()->projectLoader()->load(fixturePath('library'))));

    expect($checker->names())->not->toContain('nullable-column-accessor')->not->toContain('missing-timestamp-column')->toHaveCount(7)
        ->and(array_values(array_unique(array_map(static fn(Finding $finding): string => $finding->check, $result->findings))))
        ->toEqualCanonicalizing(['nullable-column-property', 'dropped-column-resource', 'dropped-column-fillable', 'dropped-column-default', 'renamed-column-cast'])
        ->and($result->checkDiagnostics())->toBe([]);
});

it('leaves out the findings and the unchecked columns in the skipped paths', function (): void {
    $result = services()->checker()->check(services()->checkAnalyzer()->analyze(services()->projectLoader()->load(fixturePath('library'))));

    $skipped = $result->skippingPaths(new PathPatterns(['app/Models/Book.php', 'app/Http']));

    expect(array_map(static fn(Finding $finding): string => (string) $finding->location, $skipped->findings))->toBe([
        'app/Models/Author.php:13',
        'app/Models/Author.php:19',
        'app/Models/Author.php:21',
        'app/Models/Author.php:23',
        'app/Models/Concerns/HasPublicationDate.php:12',
        'app/Models/Genre.php:7',
    ])
        ->and(array_map(static fn(Diagnostic $diagnostic): string => (string) $diagnostic->location, $result->checkDiagnostics()))->toBe(['app/Models/Book.php:30'])
        ->and($skipped->checkDiagnostics())->toBe([])
        ->and($skipped->analysis)->toBe($result->analysis);
});
