<?php

declare(strict_types=1);

it('finds a fillable attribute whose column a migration dropped or renamed', function (): void {
    expect(checkDroppedColumns('dropped-column-fillable', [
        'Post' => "class Post extends Model\n{\n    protected \$fillable = [\n        'title',\n        'summary',\n        'status',\n        'options->theme',\n    ];\n}",
    ]))->toBe([
        'app/Models/Post.php:14: posts.summary is dropped, but App\Models\Post lists summary as fillable: create(), update() and fill() set it from their input, '
            . 'and saving the model then fails on the missing column. (database/migrations/2025_01_01_000000_create_tables.php:19)',
        'app/Models/Post.php:15: posts.status is renamed to state, but App\Models\Post lists status as fillable: create(), update() and fill() set it from their input, '
            . 'and saving the model then fails on the missing column. (database/migrations/2025_01_01_000000_create_tables.php:20)',
        'app/Models/Post.php:16: posts.options is dropped, but App\Models\Post lists options->theme as fillable: create(), update() and fill() set it from their input, '
            . 'and saving the model then fails on the missing column. (database/migrations/2025_01_01_000000_create_tables.php:19)',
    ]);
});

it('finds nothing when the fillable attributes name only columns the table has', function (string $model): void {
    expect(checkDroppedColumns('dropped-column-fillable', ['Post' => $model]))->toBe([]);
})->with([
    'columns the table has' => "class Post extends Model\n{\n    protected \$fillable = ['title', 'state', 'abstract'];\n}",
    'no fillable attributes' => 'class Post extends Model {}',
]);

it('finds the attribute a trait merges into the fillable ones, and one a getter does not take over', function (): void {
    expect(checkDroppedColumns('dropped-column-fillable', [
        'Post' => "class Post extends Model\n{\n    use HasSummary;\n\n    protected function summary(): Attribute\n    {\n        return Attribute::get(fn (\$value) => \$value);\n    }\n}",
        'HasSummary' => "trait HasSummary\n{\n    public function initializeHasSummary(): void\n    {\n        \$this->mergeFillable(['summary']);\n    }\n}",
    ]))->toBe([
        'app/Models/HasSummary.php:14: posts.summary is dropped, but App\Models\HasSummary lists summary as fillable: create(), update() and fill() set it from their input, '
            . 'and saving the model then fails on the missing column. (database/migrations/2025_01_01_000000_create_tables.php:19)',
    ]);
});

it('notes a dropped column whose fillable attribute may go elsewhere', function (string $model, array $notices): void {
    expect(checkDroppedColumns('dropped-column-fillable', ['Post' => $model]))->toBe($notices);
})->with([
    'a set...Attribute() mutator' => [
        "class Post extends Model\n{\n    protected \$fillable = ['summary'];\n\n    public function setSummaryAttribute(\$value): void\n    {\n        \$this->attributes['abstract'] = \$value;\n    }\n}",
        ['dropped-column-fillable app/Models/Post.php:14: posts.summary is not checked. Eloquent sets summary through the mutator App\Models\Post::setSummaryAttribute(), which Nexus does not follow.'],
    ],
    'a save() that moves attributes to another table' => [
        "class Post extends Model\n{\n    protected \$fillable = ['summary'];\n\n    public function save(array \$options = []): bool\n    {\n        unset(\$this->attributes['summary']);\n\n        return parent::save(\$options);\n    }\n}",
        ['dropped-column-fillable app/Models/Post.php:14: posts.summary is not checked. App\Models\Post::save() changes how the model writes its attributes, which Nexus does not follow.'],
    ],
    'a list replaced in a method, which may leave the column out' => [
        "class Post extends Model\n{\n    protected \$fillable = ['summary', 'title'];\n\n    public function lock(): void\n    {\n        \$this->fillable(['title']);\n    }\n}",
        [
            'dropped-column-fillable app/Models/Post.php:16: posts.options is not checked. App\Models\Post::lock() replaces the fillable attributes of a model, which Nexus does not follow.',
            'dropped-column-fillable app/Models/Post.php:16: posts.status is not checked. App\Models\Post::lock() replaces the fillable attributes of a model, which Nexus does not follow.',
            'dropped-column-fillable app/Models/Post.php:16: posts.summary is not checked. App\Models\Post::lock() replaces the fillable attributes of a model, which Nexus does not follow.',
        ],
    ],
    'a mutator, named before a trait outside the project' => [
        "class Post extends Model\n{\n    use \\Watson\\Validating\\ValidatingTrait;\n\n    protected \$fillable = ['summary'];\n\n    public function setSummaryAttribute(\$value): void {}\n}",
        ['dropped-column-fillable app/Models/Post.php:16: posts.summary is not checked. Eloquent sets summary through the mutator App\Models\Post::setSummaryAttribute(), which Nexus does not follow.'],
    ],
    'a trait outside the project' => [
        "class Post extends Model\n{\n    use \\Watson\\Validating\\ValidatingTrait;\n\n    protected \$fillable = ['options->theme'];\n}",
        ['dropped-column-fillable app/Models/Post.php:10: posts.options is not checked. App\Models\Post uses Watson\Validating\ValidatingTrait, a trait outside the project that Nexus does not read, which may change how the model writes its attributes.'],
    ],
    'a cast class of the project' => [
        "class Post extends Model\n{\n    protected \$fillable = ['summary'];\n\n    protected \$casts = ['summary' => SummaryCast::class];\n}",
        ['dropped-column-fillable app/Models/Post.php:12: posts.summary is not checked. Eloquent sets summary through the cast App\Models\SummaryCast, whose set() Nexus does not read.'],
    ],
    'a model that writes its attributes its own way' => [
        "class Post extends Model\n{\n    protected \$fillable = ['summary'];\n\n    public function setAttribute(\$key, \$value): mixed\n    {\n        return parent::setAttribute(\$key, \$value);\n    }\n}",
        ['dropped-column-fillable app/Models/Post.php:14: posts.summary is not checked. App\Models\Post::setAttribute() changes how the model writes its attributes, which Nexus does not follow.'],
    ],
    'fillable attributes Nexus cannot read' => [
        "class Post extends Model\n{\n    protected \$fillable = ['title', \\Domain\\Fields::SUMMARY];\n}",
        array_map(
            static fn(string $column): string => "dropped-column-fillable app/Models/Post.php:12: posts.{$column} is not checked. Cannot read the \$fillable of App\\Models\\Post: Nexus reads an array of strings.",
            ['options', 'status', 'summary'],
        ),
    ],
]);

it('finds an attribute with a cast of Eloquent, which sets it under its own name', function (string $cast): void {
    $findings = checkDroppedColumns('dropped-column-fillable', [
        'Post' => "class Post extends Model\n{\n    protected \$fillable = ['summary'];\n\n    protected \$casts = ['summary' => {$cast}];\n}",
    ]);

    expect(array_map(static fn(string $finding): string => explode(': ', $finding, 2)[0] . ': ' . explode(',', explode(': ', $finding, 2)[1])[0], $findings))
        ->toBe(['app/Models/Post.php:12: posts.summary is dropped']);
})->with([
    'a primitive cast' => "'encrypted'",
    'a cast class of Laravel' => '\\Illuminate\\Database\\Eloquent\\Casts\\AsStringable::class',
]);

it('finds a dropped column the #[Fillable] attribute lists', function (): void {
    expect(checkDroppedColumns('dropped-column-fillable', [
        'Post' => "#[\\Illuminate\\Database\\Eloquent\\Attributes\\Fillable('title', 'summary')]\nclass Post extends Model {}",
    ]))->toBe([
        'app/Models/Post.php:10: posts.summary is dropped, but App\Models\Post lists summary as fillable: create(), update() and fill() set it from their input, '
            . 'and saving the model then fails on the missing column. (database/migrations/2025_01_01_000000_create_tables.php:19)',
    ]);
});

it('names the column a chain of renames ends at, or says that it ends in a drop', function (): void {
    $schema = <<<'PHP'
                Schema::create('posts', function (Blueprint $table) {
                    $table->id();
                    $table->string('title');
                    $table->string('kind');
                    $table->string('label');
                });
                Schema::table('posts', function (Blueprint $table) {
                    $table->renameColumn('title', 'name');
                    $table->renameColumn('name', 'heading');
                    $table->renameColumn('kind', 'type');
                    $table->dropColumn('type');
                    $table->renameColumn('label', 'tag');
                    $table->renameColumn('tag', 'badge');
                    $table->dropColumn('badge');
                });
        PHP;

    expect(array_map(
        static fn(string $finding): string => explode(', but', explode(': ', $finding, 2)[1])[0],
        checkProject($schema, ['Post' => "class Post extends Model\n{\n    protected \$fillable = ['title', 'kind', 'label'];\n}"], 'dropped-column-fillable'),
    ))->toBe([
        'posts.kind is renamed to type, which a later migration drops',
        'posts.label is renamed to tag, which a later migration renames and drops',
        'posts.title is renamed to heading',
    ]);
});
