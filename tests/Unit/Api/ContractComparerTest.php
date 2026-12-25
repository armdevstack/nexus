<?php

declare(strict_types=1);

use Nexus\Api\ApiContract;
use Nexus\Api\ContractChange;
use Nexus\Api\ContractChangeKind;
use Nexus\Api\ContractComparer;
use Nexus\Api\TypedValue;
use Nexus\Laravel\ListValue;
use Nexus\Laravel\ScalarValue;
use Nexus\Laravel\UnionValue;
use Nexus\Laravel\UnknownValue;

it('names each change of each resource by the field it is in', function (): void {
    $user = new TypedValue(jsonObject(['id' => ScalarValue::Integer, 'name' => ScalarValue::String]));
    $before = new ApiContract([
        'App\OldResource' => new TypedValue(jsonObject(['id' => ScalarValue::Integer])),
        'App\PostResource' => new TypedValue(jsonObject([
            'id' => ScalarValue::Integer,
            'title' => ScalarValue::String,
            'summary?' => ScalarValue::String,
            'meta' => jsonObject(['pinned' => ScalarValue::Boolean]),
            'tags' => new ListValue(ScalarValue::String),
            'author' => resourceOf('App\UserResource'),
            'legacy' => ScalarValue::String,
            'views' => ScalarValue::Integer,
            'score' => UnionValue::of(ScalarValue::Number, ScalarValue::Null),
            'gone' => ScalarValue::String,
        ], file: 'before.php')),
        'App\UserResource' => $user,
    ]);
    $after = new ApiContract([
        'App\NewResource' => new TypedValue(jsonObject(['id' => ScalarValue::Integer])),
        'App\PostResource' => new TypedValue(jsonObject([
            'id' => ScalarValue::Integer,
            'title' => UnionValue::of(ScalarValue::String, ScalarValue::Null),
            'meta' => jsonObject(['pinned' => ScalarValue::Boolean, 'color' => ScalarValue::String]),
            'tags' => new ListValue(UnionValue::of(ScalarValue::String, ScalarValue::Null)),
            'author' => resourceOf('App\UserResource', nullable: true),
            'legacy?' => ScalarValue::String,
            'views' => new UnknownValue(),
            'score' => ScalarValue::Number,
            'body' => ScalarValue::String,
        ], file: 'after.php')),
        'App\UserResource' => $user,
    ]);

    $changes = new ContractComparer()->changes($before, $after);

    expect(array_map(static fn(ContractChange $change): array => [$change->resource, $change->path, $change->kind, $change->before, $change->after, (string) $change->location], $changes))->toBe([
        ['App\NewResource', '', ContractChangeKind::ResourceAdded, null, '{id: integer}', ''],
        ['App\OldResource', '', ContractChangeKind::ResourceRemoved, '{id: integer}', null, ''],
        ['App\PostResource', 'title', ContractChangeKind::TypeChanged, 'string', 'string | null', 'after.php:1'],
        ['App\PostResource', 'summary', ContractChangeKind::OptionalFieldRemoved, 'string', null, 'before.php:1'],
        ['App\PostResource', 'meta.color', ContractChangeKind::FieldAdded, null, 'string', 'app/Http/Resources/Resource.php:1'],
        ['App\PostResource', 'tags[]', ContractChangeKind::TypeChanged, 'string', 'string | null', 'after.php:1'],
        ['App\PostResource', 'author', ContractChangeKind::TypeChanged, 'resource App\UserResource of {...}', 'resource App\UserResource of {...} | null', 'after.php:1'],
        ['App\PostResource', 'legacy', ContractChangeKind::FieldOptional, 'string', 'string', 'after.php:1'],
        ['App\PostResource', 'views', ContractChangeKind::Untold, 'integer', 'unknown', 'after.php:1'],
        ['App\PostResource', 'score', ContractChangeKind::TypeNarrowed, 'number | null', 'number', 'after.php:1'],
        ['App\PostResource', 'gone', ContractChangeKind::FieldRemoved, 'string', null, 'before.php:1'],
        ['App\PostResource', 'body', ContractChangeKind::FieldAdded, null, 'string', 'after.php:1'],
    ])
        ->and(array_map(static fn(ContractChange $change): bool => $change->kind->breaks(), $changes))
        ->toBe([false, true, true, false, false, true, true, true, false, false, true, false]);
});

it('finds no change between a contract and itself', function (): void {
    $contract = readApiContract();

    expect(new ContractComparer()->changes($contract, $contract))->toBe([]);
});
