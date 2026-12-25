<?php

declare(strict_types=1);

use Nexus\Analysis\AnalysisResult;
use Nexus\Api\ContractChange;
use Nexus\Api\ContractChangeKind;

/**
 * An analysis of a copy of the library fixture, its AuthorResource changed by the
 * replacements.
 *
 * @param array<string, string> $replacements each text of the resource by the text it
 *                                            becomes
 */
function libraryAnalysis(string $directory, array $replacements = []): AnalysisResult
{
    copyDirectory(fixturePath('library'), $directory);
    $file = "{$directory}/app/Http/Resources/AuthorResource.php";
    file_put_contents($file, strtr((string) file_get_contents($file), $replacements));

    return services()->checkAnalyzer()->analyze(services()->projectLoader()->load($directory));
}

beforeEach(function (): void {
    $this->base = temporaryDirectory();
    $this->head = temporaryDirectory();
});

afterEach(function (): void {
    removeDirectory($this->base);
    removeDirectory($this->head);
});

it('lists the changes from the contract at the base, with the ones that break a client', function (): void {
    $analysis = libraryAnalysis($this->head, [
        "            'website' => \$this->website,\n" => '',
        "'id' => \$this->id," => "'id' => \$this->when(\$this->id > 0, \$this->id),",
    ]);
    $baseAnalysis = libraryAnalysis($this->base);

    $comparison = services()->contractComparisons()->compare($analysis, $baseAnalysis, 'main', 'c0ffee');

    expect(array_map(static fn(ContractChange $change): array => [$change->path, $change->kind, (string) $change->location], $comparison->changes))->toBe([
        ['id', ContractChangeKind::FieldOptional, 'app/Http/Resources/AuthorResource.php:16'],
        ['website', ContractChangeKind::FieldRemoved, 'app/Http/Resources/AuthorResource.php:19'],
    ])
        ->and($comparison->breaking())->toBe($comparison->changes)
        ->and($comparison->analysis)->toBe($analysis)
        ->and([$comparison->base, $comparison->baseCommit])->toBe(['main', 'c0ffee'])
        ->and($comparison->baseDiagnostics)->toBe($baseAnalysis->diagnostics);
});

it('finds no change where the resources give the same JSON as at the base', function (): void {
    $comparison = services()->contractComparisons()->compare(
        libraryAnalysis($this->head, ['class AuthorResource' => "/**\n * The author.\n */\nclass AuthorResource"]),
        libraryAnalysis($this->base),
        'main',
        'c0ffee',
    );

    expect($comparison->changes)->toBe([])
        ->and($comparison->breaking())->toBe([]);
});
