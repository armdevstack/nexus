<?php

declare(strict_types=1);

use Nexus\Api\ContractChange;
use Nexus\Api\ContractChangeKind;
use Nexus\Api\ContractComparison;
use Nexus\Console\Report\ContractChangeWording;
use Nexus\Graph\SourceLocation;

/**
 * A comparison with main of the changes, on an analysis of the library fixture.
 *
 * @param list<ContractChange> $changes
 */
function comparisonOf(array $changes): ContractComparison
{
    $analysis = services()->checkAnalyzer()->analyze(services()->projectLoader()->load(fixturePath('library')));

    return new ContractComparison($analysis, 'main', 'c0ffee', [], $changes);
}

/**
 * A change of the kind to the title of PostResource, given at line 9.
 */
function titleChange(ContractChangeKind $kind, string $resource = 'App\PostResource'): ContractChange
{
    return new ContractChange($resource, 'title', $kind, 'string', 'string | null', new SourceLocation('app/PostResource.php', 9));
}

it('says what a change did in a few words, whether it breaks a client, and as a sentence', function (ContractChange $change, string $words, string $breaks, string $sentence): void {
    $wording = new ContractChangeWording();

    expect([$wording->change($change->kind), $wording->breaks($change->kind), $wording->sentence($change, 'main')])->toBe([$words, $breaks, $sentence]);
})->with([
    'a resource removed' => [
        new ContractChange('App\PostResource', '', ContractChangeKind::ResourceRemoved, '{title: string}', null),
        'resource removed', 'yes', 'App\PostResource is gone since main: a client of it breaks.',
    ],
    'a field removed' => [
        new ContractChange('App\PostResource', 'title', ContractChangeKind::FieldRemoved, 'string', null, new SourceLocation('app/PostResource.php', 9)),
        'removed', 'yes', 'title of App\PostResource, given at main in app/PostResource.php:9, is gone: a client that reads it breaks.',
    ],
    'a field that may be missing' => [
        new ContractChange('App\PostResource', 'title', ContractChangeKind::FieldOptional, 'string', 'string', new SourceLocation('app/PostResource.php', 9)),
        'may be missing', 'yes', 'title of App\PostResource may be missing, where at main it was always there: a client that reads it breaks.',
    ],
    'JSON a client may not take' => [
        titleChange(ContractChangeKind::TypeChanged),
        'JSON changed', 'yes', 'title of App\PostResource gives string | null, where at main it gave string: a client of that JSON breaks.',
    ],
    'JSON Nexus cannot tell' => [
        new ContractChange('App\PostResource', 'title', ContractChangeKind::Untold, 'string', 'unknown', new SourceLocation('app/PostResource.php', 9)),
        'JSON Nexus cannot tell', 'maybe', 'title of App\PostResource gives unknown, where at main it gave string, and Nexus cannot tell whether a client takes it.',
    ],
    'JSON a client takes' => [
        new ContractChange('App\PostResource', 'title', ContractChangeKind::TypeNarrowed, 'string | null', 'string', new SourceLocation('app/PostResource.php', 9)),
        'JSON changed, still fits', 'no', 'title of App\PostResource gives string, where at main it gave string | null: a client of that JSON takes it.',
    ],
    'a field added' => [
        new ContractChange('App\PostResource', 'author.name', ContractChangeKind::FieldAdded, null, 'string', new SourceLocation('app/PostResource.php', 9)),
        'added', 'no', 'author.name of App\PostResource is new since main: string.',
    ],
    'a field the JSON could lack removed' => [
        new ContractChange('App\PostResource', 'title', ContractChangeKind::OptionalFieldRemoved, 'string', null),
        'removed, was optional', 'no', 'title of App\PostResource, which the JSON could lack, given at main, is gone: a client reads it only where it is there.',
    ],
    'a resource added' => [
        new ContractChange('App\PostResource', '', ContractChangeKind::ResourceAdded, null, '{title: string}'),
        'resource added', 'no', 'App\PostResource is new since main.',
    ],
]);

it('sums up how many changes there are, to how many resources, and how many break a client', function (array $changes, string $summary): void {
    expect(new ContractChangeWording()->summary(comparisonOf($changes)))->toBe($summary);
})->with([
    'none' => [[], 'The JSON of the API resources is the same as at main.'],
    'one that does not break' => [
        [titleChange(ContractChangeKind::FieldAdded)],
        '1 change to the JSON of 1 API resource since main; none breaks a client of the contract there.',
    ],
    'one that breaks' => [
        [titleChange(ContractChangeKind::TypeChanged), titleChange(ContractChangeKind::FieldAdded, 'App\UserResource')],
        '2 changes to the JSON of 2 API resources since main; 1 breaks a client of the contract there.',
    ],
    'some that break and one Nexus cannot tell' => [
        [titleChange(ContractChangeKind::TypeChanged), titleChange(ContractChangeKind::FieldRemoved), titleChange(ContractChangeKind::Untold)],
        '3 changes to the JSON of 1 API resource since main; 2 break a client of the contract there. Nexus cannot tell whether 1 of them does.',
    ],
    'some Nexus cannot tell' => [
        [titleChange(ContractChangeKind::Untold), titleChange(ContractChangeKind::Untold, 'App\UserResource')],
        '2 changes to the JSON of 2 API resources since main; none breaks a client of the contract there. Nexus cannot tell whether 2 of them do.',
    ],
]);
