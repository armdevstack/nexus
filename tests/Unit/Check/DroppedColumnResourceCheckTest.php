<?php

declare(strict_types=1);

it('finds a resource that reads a dropped or renamed column of its model', function (): void {
    expect(checkDroppedColumns('dropped-column-resource', [
        'Post' => 'class Post extends Model {}',
        'PostResource' => resourceReading("'title' => \$this->title, 'summary' => \$this->summary, 'status' => \$this['status']"),
    ]))->toBe([
        'app/Models/PostResource.php:17: posts.status is renamed to state, but App\Models\PostResource reads status from App\Models\Post: '
            . 'the attribute is always null, or throws a MissingAttributeException where Model::preventAccessingMissingAttributes() is on, so the field built from it is null or left out of every response. (database/migrations/2025_01_01_000000_create_tables.php:20)',
        'app/Models/PostResource.php:17: posts.summary is dropped, but App\Models\PostResource reads summary from App\Models\Post: '
            . 'the attribute is always null, or throws a MissingAttributeException where Model::preventAccessingMissingAttributes() is on, so the field built from it is null or left out of every response. (database/migrations/2025_01_01_000000_create_tables.php:19)',
    ]);
});

it('finds a read through a cast class of Laravel, which reads the column itself', function (): void {
    expect(checkDroppedColumns('dropped-column-resource', [
        'Post' => "class Post extends Model\n{\n    protected \$casts = ['summary' => \\Illuminate\\Database\\Eloquent\\Casts\\AsStringable::class];\n}",
        'PostResource' => resourceReading("'summary' => \$this->summary"),
    ]))->toHaveCount(1);
});

it('finds nothing where the model makes the attribute, or the resource reads what the table has', function (string $model, string $entries): void {
    expect(checkDroppedColumns('dropped-column-resource', ['Post' => $model, 'PostResource' => resourceReading($entries)]))->toBe([]);
})->with([
    'columns the table has' => ['class Post extends Model {}', "'title' => \$this->title, 'state' => \$this->state"],
    'an accessor' => ["class Post extends Model\n{\n    public function getSummaryAttribute(): string\n    {\n        return '';\n    }\n}", "'summary' => \$this->summary"],
    'a relation' => ["class Post extends Model\n{\n    public function status(): BelongsTo\n    {\n        return \$this->belongsTo(Status::class);\n    }\n}", "'status' => \$this->status"],
]);

it('notes a read Nexus cannot hold against the table', function (array $models, array $notices): void {
    expect(checkDroppedColumns('dropped-column-resource', $models))->toBe($notices);
})->with([
    'a cast class of the project' => [
        [
            'Post' => "class Post extends Model\n{\n    protected \$casts = ['summary' => SummaryCast::class];\n}",
            'SummaryCast' => "class SummaryCast implements \\Illuminate\\Contracts\\Database\\Eloquent\\CastsAttributes\n{\n    public function get(\$model, string \$key, mixed \$value, array \$attributes): mixed {}\n\n    public function set(\$model, string \$key, mixed \$value, array \$attributes): mixed {}\n}",
            'PostResource' => resourceReading("'summary' => \$this->summary"),
        ],
        ['dropped-column-resource app/Models/Post.php:12: posts.summary is not checked in App\Models\PostResource. App\Models\Post reads summary through App\Models\SummaryCast, whose get() may build it from other columns.'],
    ],
    'a model that reads its attributes its own way' => [
        [
            'Post' => "class Post extends Model\n{\n    public function getAttribute(\$key): mixed\n    {\n        return parent::getAttribute(\$key);\n    }\n}",
            'PostResource' => resourceReading("'summary' => \$this->summary"),
        ],
        ['dropped-column-resource app/Models/Post.php:12: posts.summary is not checked in App\Models\PostResource. App\Models\Post::getAttribute() changes how the model reads its attributes, which Nexus does not follow.'],
    ],
    'a resource that passes reads on its own way' => [
        [
            'Post' => 'class Post extends Model {}',
            'PostResource' => "/**\n * @mixin Post\n */\nclass PostResource extends \\Illuminate\\Http\\Resources\\Json\\JsonResource\n{\n    public function __get(\$key)\n    {\n        return null;\n    }\n}",
        ],
        [
            'dropped-column-resource app/Models/PostResource.php:15: posts.options is not checked in App\Models\PostResource. App\Models\PostResource::__get() decides what the resource reads from what it wraps, which Nexus does not follow.',
            'dropped-column-resource app/Models/PostResource.php:15: posts.status is not checked in App\Models\PostResource. App\Models\PostResource::__get() decides what the resource reads from what it wraps, which Nexus does not follow.',
            'dropped-column-resource app/Models/PostResource.php:15: posts.summary is not checked in App\Models\PostResource. App\Models\PostResource::__get() decides what the resource reads from what it wraps, which Nexus does not follow.',
        ],
    ],
]);

it('notes a read another model the resource wraps has a column for', function (): void {
    $schema = DROPPED_COLUMNS_SCHEMA . "\n            Schema::create('pages', function (Blueprint \$table) {\n                \$table->id();\n                \$table->string('summary')->nullable();\n            });";

    expect(checkProject($schema, [
        'Post' => 'class Post extends Model {}',
        'Page' => 'class Page extends Model {}',
        'PostResource' => "/**\n * @mixin Post\n * @mixin Page\n */\nclass PostResource extends \\Illuminate\\Http\\Resources\\Json\\JsonResource\n{\n"
            . "    public function toArray(\\Illuminate\\Http\\Request \$request): array\n    {\n        return ['summary' => \$this->summary];\n    }\n}",
    ], 'dropped-column-resource'))->toBe([
        'dropped-column-resource app/Models/PostResource.php:18: posts.summary is not checked in App\Models\PostResource. The resource also wraps App\Models\Page, whose table has summary, and Nexus does not tell which model the read is for.',
    ]);
});

it('reports a read a shared parent resource makes once', function (): void {
    $parent = "abstract class BaseResource extends \\Illuminate\\Http\\Resources\\Json\\JsonResource\n{\n    protected function common(): array\n    {\n        return ['summary' => \$this->summary];\n    }\n}";

    expect(checkDroppedColumns('dropped-column-resource', [
        'Post' => 'class Post extends Model {}',
        'BaseResource' => $parent,
        'PostResource' => "/**\n * @mixin Post\n */\nclass PostResource extends BaseResource {}",
        'PostSummary' => "/**\n * @mixin Post\n */\nclass PostSummary extends BaseResource {}",
    ]))->toBe([
        'app/Models/BaseResource.php:14: posts.summary is dropped, but App\Models\BaseResource reads summary from App\Models\Post: '
            . 'the attribute is always null, or throws a MissingAttributeException where Model::preventAccessingMissingAttributes() is on, so the field built from it is null or left out of every response. (database/migrations/2025_01_01_000000_create_tables.php:19)',
    ]);
});

it('notes a dropped column a macro may add back', function (): void {
    $schema = DROPPED_COLUMNS_SCHEMA . "\n            Schema::table('posts', fn (Blueprint \$table) => \$table->userstamps());";

    expect(checkProject($schema, ['Post' => 'class Post extends Model {}', 'PostResource' => resourceReading("'summary' => \$this->summary")], 'dropped-column-resource'))->toBe([
        'dropped-column-resource database/migrations/2025_01_01_000000_create_tables.php:22: posts.summary is not checked in App\Models\PostResource. '
            . 'A migration changes its table after it went, at database/migrations/2025_01_01_000000_create_tables.php:22, in a way Nexus could not read, so it may be back.',
    ]);
});

it('notes a read another model the resource wraps may be for, whose table Nexus does not know', function (): void {
    expect(checkDroppedColumns('dropped-column-resource', [
        'Post' => 'class Post extends Model {}',
        'Comment' => 'class Comment extends Model {}',
        'PostResource' => "/**\n * @mixin Post\n * @mixin Comment\n */\nclass PostResource extends \\Illuminate\\Http\\Resources\\Json\\JsonResource\n{\n"
            . "    public function toArray(\\Illuminate\\Http\\Request \$request): array\n    {\n        return ['summary' => \$this->summary];\n    }\n}",
    ]))->toBe([
        'dropped-column-resource app/Models/PostResource.php:18: posts.summary is not checked in App\Models\PostResource. The resource also wraps App\Models\Comment, whose table Nexus does not know, so the read may be for that model.',
    ]);
});

it('notes a read named like an aggregate of a relation of the model, and finds one named so without the relation', function (): void {
    $schema = "        Schema::create('posts', function (Blueprint \$table) {\n            \$table->id();\n            \$table->integer('comments_count');\n            \$table->integer('tickets_count');\n        });\n"
        . "        Schema::table('posts', fn (Blueprint \$table) => \$table->dropColumn(['comments_count', 'tickets_count']));";
    $reported = checkProject($schema, [
        'Post' => "class Post extends Model\n{\n    protected \$withCount = ['comments'];\n\n    public function comments(): \\Illuminate\\Database\\Eloquent\\Relations\\HasMany\n    {\n        return \$this->hasMany(Post::class);\n    }\n}",
        'PostResource' => resourceReading("'comments' => \$this->comments_count, 'tickets' => \$this->tickets_count"),
    ], 'dropped-column-resource');

    expect($reported)->toHaveCount(2)
        ->and($reported[0])->toStartWith('app/Models/PostResource.php:17: posts.tickets_count is dropped')
        ->and($reported[1])->toBe('dropped-column-resource app/Models/PostResource.php:17: posts.comments_count is not checked in App\Models\PostResource. '
            . 'comments_count is named like an aggregate of the relation App\Models\Post::comments(), which a query adds with withCount() or a method like it.');
});
