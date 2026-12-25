<?php

declare(strict_types=1);

it('finds a default whose column a migration dropped or renamed', function (): void {
    expect(checkDroppedColumns('dropped-column-default', [
        'Post' => "class Post extends Model\n{\n    protected \$attributes = [\n        'title' => 'Untitled',\n        'summary' => '',\n        'status' => 'draft',\n        'options' => '{}',\n    ];\n}",
    ]))->toBe([
        'app/Models/Post.php:14: posts.summary is dropped, but App\Models\Post gives summary a default in $attributes: every new model starts with it, '
            . 'and saving one then fails on the missing column. (database/migrations/2025_01_01_000000_create_tables.php:19)',
        'app/Models/Post.php:15: posts.status is renamed to state, but App\Models\Post gives status a default in $attributes: every new model starts with it, '
            . 'and saving one then fails on the missing column. (database/migrations/2025_01_01_000000_create_tables.php:20)',
        'app/Models/Post.php:16: posts.options is dropped, but App\Models\Post gives options a default in $attributes: every new model starts with it, '
            . 'and saving one then fails on the missing column. (database/migrations/2025_01_01_000000_create_tables.php:19)',
    ]);
});

it('finds nothing in defaults of columns the table has', function (string $model): void {
    expect(checkDroppedColumns('dropped-column-default', ['Post' => $model]))->toBe([]);
})->with([
    'columns the table has' => "class Post extends Model\n{\n    protected \$attributes = ['title' => 'Untitled', 'state' => 'draft'];\n}",
    'no defaults' => 'class Post extends Model {}',
    'a trait outside the project, with no default of a dropped column' => "class Post extends Model\n{\n    use \\Watson\\Validating\\ValidatingTrait;\n\n    protected \$attributes = ['state' => 'draft'];\n}",
]);

it('finds the default a parent gives, even through a mutator, which a default does not go through', function (): void {
    expect(checkDroppedColumns('dropped-column-default', [
        'Post' => "class Post extends Content\n{\n    public function setSummaryAttribute(\$value): void\n    {\n        \$this->attributes['abstract'] = \$value;\n    }\n}",
        'Content' => "abstract class Content extends Model\n{\n    protected \$attributes = ['summary' => ''];\n}",
    ]))->toBe([
        'app/Models/Content.php:12: posts.summary is dropped, but App\Models\Content gives summary a default in $attributes: every new model starts with it, '
            . 'and saving one then fails on the missing column. (database/migrations/2025_01_01_000000_create_tables.php:19)',
    ]);
});

it('notes a dropped column whose default may not be inserted, or which defaults Nexus cannot read may name', function (string $model, array $notices): void {
    expect(checkDroppedColumns('dropped-column-default', ['Post' => $model]))->toBe($notices);
})->with([
    'a save() that removes the default' => [
        "class Post extends Model\n{\n    protected \$attributes = ['summary' => ''];\n\n    public function save(array \$options = []): bool\n    {\n        unset(\$this->attributes['summary']);\n\n        return parent::save(\$options);\n    }\n}",
        ['dropped-column-default app/Models/Post.php:14: posts.summary is not checked. App\Models\Post::save() changes how the model inserts its attributes, which Nexus does not follow.'],
    ],
    'a trait outside the project' => [
        "class Post extends Model\n{\n    use \\Watson\\Validating\\ValidatingTrait;\n\n    protected \$attributes = ['status' => 'draft'];\n}",
        ['dropped-column-default app/Models/Post.php:10: posts.status is not checked. App\Models\Post uses Watson\Validating\ValidatingTrait, a trait outside the project that Nexus does not read, which may change how the model inserts its attributes.'],
    ],
    'a key Nexus cannot read' => [
        "class Post extends Model\n{\n    protected \$attributes = [\n        'summary' => '',\n        \\Domain\\Columns::STATUS => 'draft',\n    ];\n}",
        [
            'dropped-column-default app/Models/Post.php:12: posts.options is not checked. Cannot read the $attributes of App\Models\Post: Nexus reads an array with string keys.',
            'dropped-column-default app/Models/Post.php:12: posts.status is not checked. Cannot read the $attributes of App\Models\Post: Nexus reads an array with string keys.',
            'dropped-column-default app/Models/Post.php:12: posts.summary is not checked. Cannot read the $attributes of App\Models\Post: Nexus reads an array with string keys.',
        ],
    ],
]);

it('finds a default defaults() gives a dropped column, beside those of $attributes', function (): void {
    expect(checkDroppedColumns('dropped-column-default', [
        'Post' => "class Post extends Model\n{\n    use \\Illuminate\\Database\\Eloquent\\Concerns\\HasDefaultAttributes;\n\n    protected \$attributes = ['summary' => ''];\n\n    protected function defaults(): array\n    {\n        return ['title' => 'Untitled', 'summary' => ''];\n    }\n}",
    ]))->toBe([
        'app/Models/Post.php:14: posts.summary is dropped, but App\\Models\\Post gives summary a default in $attributes: every new model starts with it, '
            . 'and saving one then fails on the missing column. (database/migrations/2025_01_01_000000_create_tables.php:19)',
        'app/Models/Post.php:18: posts.summary is dropped, but App\\Models\\Post gives summary a default in defaults(): every new model starts with it, '
            . 'and saving one then fails on the missing column. (database/migrations/2025_01_01_000000_create_tables.php:19)',
    ]);
});

it('notes the dropped columns a defaults() Nexus cannot read may give a default', function (): void {
    expect(checkDroppedColumns('dropped-column-default', [
        'Post' => "class Post extends Model\n{\n    use \\Illuminate\\Database\\Eloquent\\Concerns\\HasDefaultAttributes;\n\n    protected \$attributes = ['summary' => ''];\n\n    protected function defaults(): array\n    {\n        return config('posts.defaults');\n    }\n}",
    ]))->toBe([
        'app/Models/Post.php:14: posts.summary is dropped, but App\\Models\\Post gives summary a default in $attributes: every new model starts with it, '
            . 'and saving one then fails on the missing column. (database/migrations/2025_01_01_000000_create_tables.php:19)',
        'dropped-column-default app/Models/Post.php:16: posts.options is not checked. Cannot read what App\\Models\\Post::defaults() returns: Nexus reads a method whose only return, at its end, gives an array with string keys.',
        'dropped-column-default app/Models/Post.php:16: posts.status is not checked. Cannot read what App\\Models\\Post::defaults() returns: Nexus reads a method whose only return, at its end, gives an array with string keys.',
    ]);
});
