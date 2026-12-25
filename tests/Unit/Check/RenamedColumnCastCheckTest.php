<?php

declare(strict_types=1);

it('finds a cast left on the old name of a renamed column, and not one of a dropped column', function (): void {
    expect(checkDroppedColumns('renamed-column-cast', [
        'Post' => "class Post extends Model\n{\n    protected \$casts = [\n        'title' => 'string',\n        'summary' => 'string',\n        'status' => 'datetime',\n    ];\n}",
    ]))->toBe([
        'app/Models/Post.php:15: posts.status is renamed to state, but App\Models\Post still casts status, and state has no cast: '
            . 'Eloquent reads state as the database returns it, without the cast datetime. (database/migrations/2025_01_01_000000_create_tables.php:20)',
    ]);
});

it('finds nothing where the new name has its cast or its accessor', function (string $model): void {
    expect(checkDroppedColumns('renamed-column-cast', ['Post' => $model]))->toBe([]);
})->with([
    'the cast moved to the new name' => "class Post extends Model\n{\n    protected \$casts = ['state' => 'datetime'];\n}",
    'casts of both names' => "class Post extends Model\n{\n    protected \$casts = ['status' => 'datetime', 'state' => 'datetime'];\n}",
    'no casts' => 'class Post extends Model {}',
    'an accessor that makes the new name' => "class Post extends Model\n{\n    protected \$casts = ['status' => 'datetime'];\n\n    public function getStateAttribute(\$value)\n    {\n        return \$value;\n    }\n}",
    'a cast Nexus cannot read on the new name' => "class Post extends Model\n{\n    protected function casts(): array\n    {\n        return ['status' => 'datetime', 'state' => static::stateCast()];\n    }\n}",
]);

it('names every cast the old name may have, at the entry that names one last', function (): void {
    expect(checkDroppedColumns('renamed-column-cast', [
        'Post' => "class Post extends Content\n{\n    use HasStatus;\n}",
        'Content' => "abstract class Content extends Model\n{\n    protected function casts(): array\n    {\n        return ['status' => 'datetime'];\n    }\n}",
        'HasStatus' => "trait HasStatus\n{\n    public function initializeHasStatus(): void\n    {\n        \$this->mergeCasts(['status' => 'immutable_datetime']);\n    }\n}",
    ]))->toBe([
        'app/Models/HasStatus.php:14: posts.status is renamed to state, but App\Models\HasStatus still casts status, and state has no cast: '
            . 'Eloquent reads state as the database returns it, without the cast datetime or immutable_datetime. (database/migrations/2025_01_01_000000_create_tables.php:20)',
    ]);
});

it('follows a column through every rename, and drops the matter when the column is dropped in the end', function (): void {
    $schema = <<<'PHP'
                Schema::create('posts', function (Blueprint $table) {
                    $table->id();
                    $table->string('status');
                    $table->string('kind');
                });
                Schema::table('posts', function (Blueprint $table) {
                    $table->renameColumn('status', 'state');
                    $table->renameColumn('state', 'phase');
                    $table->renameColumn('kind', 'type');
                    $table->dropColumn('type');
                });
        PHP;

    expect(checkProject($schema, [
        'Post' => "class Post extends Model\n{\n    protected \$casts = ['status' => 'datetime', 'kind' => 'string'];\n}",
    ], 'renamed-column-cast'))->toBe([
        'app/Models/Post.php:12: posts.status is renamed to phase, but App\Models\Post still casts status, and phase has no cast: '
            . 'Eloquent reads phase as the database returns it, without the cast datetime. (database/migrations/2025_01_01_000000_create_tables.php:15)',
    ]);
});

it('notes a renamed column whose cast Nexus cannot hold against the new name', function (array $models, array $notices): void {
    expect(checkDroppedColumns('renamed-column-cast', $models))->toBe($notices);
})->with([
    'a cast class of the project, which may build the attribute from other columns' => [
        [
            'Post' => "class Post extends Model\n{\n    protected \$casts = ['status' => StatusCast::class];\n}",
            'StatusCast' => "class StatusCast implements \\Illuminate\\Contracts\\Database\\Eloquent\\CastsAttributes\n{\n    public function get(\$model, string \$key, mixed \$value, array \$attributes): mixed {}\n\n    public function set(\$model, string \$key, mixed \$value, array \$attributes): mixed {}\n}",
        ],
        ['renamed-column-cast app/Models/Post.php:12: posts.status is not checked. Eloquent reads status through the cast App\Models\StatusCast, whose get() Nexus does not read.'],
    ],
    'a cast Nexus cannot read' => [
        ['Post' => "class Post extends Model\n{\n    protected function casts(): array\n    {\n        return ['status' => static::statusCast()];\n    }\n}"],
        ['renamed-column-cast app/Models/Post.php:14: posts.status is not checked. Cannot read the cast App\Models\Post gives status: Nexus reads a string, a class or an array of those.'],
    ],
    'casts Nexus cannot see' => [
        ['Post' => "class Post extends Model\n{\n    protected function casts(): array\n    {\n        return \$this->moreCasts();\n    }\n}"],
        ['renamed-column-cast app/Models/Post.php:12: posts.status is not checked. Cannot read what App\Models\Post::casts() returns: Nexus reads a method whose only return, at its end, gives an array, parent::casts() or array_merge() of those.'],
    ],
    'a model that reads its attributes its own way' => [
        ['Post' => "class Post extends Model\n{\n    protected \$casts = ['status' => 'datetime'];\n\n    public function getAttribute(\$key): mixed\n    {\n        return parent::getAttribute(\$key);\n    }\n}"],
        ['renamed-column-cast app/Models/Post.php:14: posts.status is not checked. App\Models\Post::getAttribute() changes how the model reads its attributes, which Nexus does not follow.'],
    ],
]);

it('leaves alone a new name Eloquent casts itself', function (string $model): void {
    $schema = "        Schema::create('posts', function (Blueprint \$table) {\n            \$table->id('key');\n            \$table->timestamp('removed_at')->nullable();\n            \$table->timestamp('made')->nullable();\n            \$table->timestamp('updated_at')->nullable();\n        });\n"
        . "        Schema::table('posts', function (Blueprint \$table) {\n            \$table->renameColumn('removed_at', 'deleted_at');\n            \$table->renameColumn('made', 'created_at');\n            \$table->renameColumn('key', 'id');\n        });";

    expect(checkProject($schema, ['Post' => $model], 'renamed-column-cast'))->toBe([]);
})->with([
    'the soft delete column' => ["class Post extends Model\n{\n    use \\Illuminate\\Database\\Eloquent\\SoftDeletes;\n\n    protected \$casts = ['removed_at' => 'datetime'];\n}"],
    'a timestamp column' => ["class Post extends Model\n{\n    protected \$casts = ['made' => 'datetime'];\n}"],
    'the key' => ["class Post extends Model\n{\n    protected \$casts = ['key' => 'integer'];\n}"],
]);

it('reports a cast that models share through a parent once', function (): void {
    expect(checkDroppedColumns('renamed-column-cast', [
        'Post' => 'class Post extends Content {}',
        'Page' => "class Page extends Content\n{\n    protected \$table = 'posts';\n}",
        'Content' => "abstract class Content extends Model\n{\n    protected \$casts = ['status' => 'datetime'];\n}",
    ]))->toBe([
        'app/Models/Content.php:12: posts.status is renamed to state, but App\Models\Content still casts status, and state has no cast: '
            . 'Eloquent reads state as the database returns it, without the cast datetime. (database/migrations/2025_01_01_000000_create_tables.php:20)',
    ]);
});
