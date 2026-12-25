<?php

declare(strict_types=1);

use Nexus\Analysis\ModelTable;
use Nexus\Api\ModelFacts;
use Nexus\Api\StoredJson;
use Nexus\Diagnostics\Doubt;
use Nexus\Graph\Node;
use Nexus\Graph\NodeId;
use Nexus\Graph\NodeKind;
use Nexus\Graph\SourceLocation;
use Nexus\Laravel\DatabaseDriver;
use Nexus\Laravel\KeyCast;
use Nexus\Laravel\ModelCasts;
use Nexus\Laravel\ModelSoftDeletes;
use Nexus\Laravel\ModelTimestamps;
use Nexus\Laravel\ProjectDatabase;
use Nexus\Php\ClassIndex;

/**
 * The facts of App\Models\Post, whose posts table has the columns, each `[type, nullable]`
 * or `[type, nullable, unread]`.
 *
 * @param array<string, array{0: string, 1: bool, 2?: string}>|null $columns null for a table
 *                                                                          no migration
 *                                                                          creates
 * @param string|null $unread where the migrations change the table in a way Nexus could not
 *                            read
 */
function postFacts(
    ?array $columns,
    ?DatabaseDriver $driver = DatabaseDriver::Sqlite,
    ModelCasts $casts = new ModelCasts(),
    KeyCast $key = new KeyCast('int'),
    ModelTimestamps $timestamps = new ModelTimestamps('created_at', 'updated_at'),
    ?string $unread = null,
): ModelFacts {
    $nodes = [];

    foreach ($columns ?? [] as $name => $column) {
        $nodes[$name] = new Node(NodeId::column('posts', $name), NodeKind::Column, "posts.{$name}", [
            'name' => $name, 'type' => $column[0], 'nullable' => $column[1], 'unread' => $column[2] ?? null,
        ], new SourceLocation('database/migrations/create_posts.php', 12));
    }

    $table = $columns === null ? null : new ModelTable(new Node(NodeId::table('posts'), NodeKind::Table, 'posts', ['unread' => $unread]), $nodes);

    return new ModelFacts(
        'App\Models\Post',
        new SourceLocation('app/Models/Post.php', 9),
        $casts,
        'id',
        $key,
        $timestamps,
        new ModelSoftDeletes(),
        $table,
        new ProjectDatabase($driver, $driver === null ? 'config/database.php names the default connection in a way Nexus does not read.' : "The driver is {$driver->value}."),
    );
}

/**
 * The JSON StoredJson tells the attribute of the facts gives, as `json | doubt`.
 */
function storedJsonOf(ModelFacts $model, string $attribute): ?string
{
    $value = new StoredJson(services()->castJson(), services()->castTypes(), services()->columnJson())->of(new ClassIndex(), $model, $attribute);

    $doubt = $value?->doubts[0] ?? null;

    return $value === null ? null : $value->value->key() . match (true) {
        $doubt === null => '',
        $doubt->location === null => " | {$doubt->reason}",
        default => " | {$doubt->location}: {$doubt->reason}",
    };
}

it('tells the JSON the driver gives a column', function (): void {
    $columns = ['id' => ['id', false], 'published' => ['boolean', false], 'year' => ['year', true]];

    expect([
        storedJsonOf(postFacts($columns, DatabaseDriver::PgSql), 'published'),
        storedJsonOf(postFacts($columns, DatabaseDriver::MySql), 'published'),
        storedJsonOf(postFacts($columns, DatabaseDriver::MySql), 'year'),
        storedJsonOf(postFacts($columns, DatabaseDriver::Sqlite), 'year'),
    ])->toBe(['boolean', 'integer', 'string | null', 'integer | null']);
});

it('says why it cannot tell the JSON of a column', function (ModelFacts $model, string $attribute, ?string $expected): void {
    expect(storedJsonOf($model, $attribute))->toBe($expected);
})->with([
    'a table no migration creates' => [
        postFacts(null),
        'title',
        'unknown | app/Models/Post.php:9: No migration creates the table of App\Models\Post, so Nexus does not know its columns.',
    ],
    'a driver Nexus cannot read' => [
        postFacts(['title' => ['string', false]], null),
        'title',
        'unknown | app/Models/Post.php:9: config/database.php names the default connection in a way Nexus does not read.',
    ],
    'a column a change Nexus cannot read follows' => [
        postFacts(['title' => ['string', false, 'database/migrations/rename.php:8']]),
        'title',
        'unknown | database/migrations/create_posts.php:12: Nexus could not read every change the migrations make to posts.title, at database/migrations/rename.php:8 for one.',
    ],
    'a column type whose JSON Nexus cannot tell' => [
        postFacts(['avatar' => ['binary', true]]),
        'avatar',
        'unknown | database/migrations/create_posts.php:12: Nexus cannot tell the JSON sqlite gives posts.avatar, a column of the type binary.',
    ],
    'a column a table Nexus could not read may have' => [
        postFacts([], unread: 'database/migrations/alter.php:8'),
        'title',
        'unknown | app/Models/Post.php:9: Nexus could not read every change the migrations make to posts, at database/migrations/alter.php:8 for one, so the table may have columns it does not know.',
    ],
    'a column the table does not have' => [postFacts([]), 'title', null],
]);

it('joins the JSON of each cast that may apply', function (ModelFacts $model, string $attribute, ?string $expected): void {
    expect(storedJsonOf($model, $attribute))->toBe($expected);
})->with([
    'a cast mergeCasts() may add' => [
        postFacts(['views' => ['string', false]], casts: new ModelCasts(merged: ['views' => ['integer']])),
        'views',
        'integer | string',
    ],
    'a key cast Nexus doubts' => [
        postFacts(['id' => ['uuid', false]], key: new KeyCast('int', new Doubt('The key may not be incremented.'))),
        'id',
        'integer | string | The key may not be incremented.',
    ],
    'a key without a column' => [postFacts([]), 'id', null],
    'timestamps Nexus doubts' => [
        postFacts(['created_at' => ['integer', true]], timestamps: new ModelTimestamps('created_at', 'updated_at', new Doubt('The model may not use timestamps.'))),
        'created_at',
        'string | null | integer | The model may not use timestamps.',
    ],
]);
