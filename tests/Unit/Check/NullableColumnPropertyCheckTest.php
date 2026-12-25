<?php

declare(strict_types=1);

/**
 * Runs the check of this file on a project of one migration and the given models.
 *
 * @param string $schema as checkProject() takes it
 * @param array<string, string> $models as modelFiles() takes them
 *
 * @return list<string> as checkProject() gives them
 */
function checkNullableProperties(string $schema, array $models): array
{
    return checkProject($schema, $models, 'nullable-column-property');
}

it('finds a @property that declares a nullable column never null', function (): void {
    $schema = <<<'PHP'
                Schema::create('posts', function (Blueprint $table) {
                    $table->id();
                    $table->string('summary')->nullable();
                    $table->string('subtitle')->nullable();
                    $table->string('title');
                    $table->string('slug')->nullable();
                    $table->json('meta')->nullable();
                    $table->string('secret')->nullable();
                });
        PHP;

    expect(checkNullableProperties($schema, [
        'Post' => <<<'PHP'
            /**
             * @property int $id
             * @property string $summary
             * @property ?string $subtitle
             * @property string $title
             * @property string|null $slug
             * @property mixed $meta
             * @property-write string $secret
             */
            class Post extends Model {}
            PHP,
    ]))->toBe([
        'app/Models/Post.php:12: posts.summary is nullable, but App\Models\Post declares @property string $summary: '
            . 'PHPStan and IDEs take the attribute for never null and miss the code that breaks on NULL. (database/migrations/2025_01_01_000000_create_tables.php:11)',
    ]);
});

it('finds the @property-read a parent shares once for each nullable column, however many models share the table', function (): void {
    $schema = <<<'PHP'
                Schema::create('posts', function (Blueprint $table) {
                    $table->string('slug')->nullable();
                });
                Schema::create('pages', function (Blueprint $table) {
                    $table->string('slug')->nullable();
                });
        PHP;

    expect(checkNullableProperties($schema, [
        'Content' => "/**\n * @property-read string \$slug\n */\nabstract class Content extends Model {}",
        'Post' => 'class Post extends Content {}',
        'Page' => 'class Page extends Content {}',
        'Article' => "class Article extends Content\n{\n    protected \$table = 'posts';\n}",
    ]))->toBe([
        'app/Models/Content.php:11: pages.slug is nullable, but App\Models\Content declares @property-read string $slug: '
            . 'PHPStan and IDEs take the attribute for never null and miss the code that breaks on NULL. (database/migrations/2025_01_01_000000_create_tables.php:13)',
        'app/Models/Content.php:11: posts.slug is nullable, but App\Models\Content declares @property-read string $slug: '
            . 'PHPStan and IDEs take the attribute for never null and miss the code that breaks on NULL. (database/migrations/2025_01_01_000000_create_tables.php:10)',
    ]);
});

it('leaves an attribute with an accessor to the accessor, which decides what it reads', function (): void {
    $schema = "        Schema::create('posts', function (Blueprint \$table) {\n            \$table->string('summary')->nullable();\n        });";

    expect(checkNullableProperties($schema, [
        'Post' => <<<'PHP'
            /**
             * @property string $summary
             */
            class Post extends Model
            {
                public function getSummaryAttribute(?string $value): string
                {
                    return $value ?? '';
                }
            }
            PHP,
    ]))->toBe([]);
});

it('counts the timestamps Laravel creates as nullable here too', function (): void {
    $schema = "        Schema::create('posts', function (Blueprint \$table) {\n            \$table->timestamps();\n        });";

    expect(checkNullableProperties($schema, [
        'Post' => "/**\n * @property Carbon \$created_at\n * @property Carbon|null \$updated_at\n */\nclass Post extends Model {}",
    ]))->toBe([
        'app/Models/Post.php:11: posts.created_at is nullable, but App\Models\Post declares @property Carbon $created_at: '
            . 'PHPStan and IDEs take the attribute for never null and miss the code that breaks on NULL. (database/migrations/2025_01_01_000000_create_tables.php:10)',
    ]);
});

it('reads NULL through the casts that keep it, and notes the casts it cannot tell about', function (): void {
    $schema = <<<'PHP'
                Schema::create('posts', function (Blueprint $table) {
                    $table->timestamp('published_at')->nullable();
                    $table->string('status')->nullable();
                    $table->unsignedInteger('views')->nullable();
                    $table->string('price')->nullable();
                    $table->float('rating')->nullable();
                    $table->boolean('flag')->nullable();
                });
        PHP;

    expect(checkNullableProperties($schema, [
        'Status' => "enum Status: string\n{\n    case Draft = 'draft';\n}",
        'MoneyCast' => 'final class MoneyCast implements \\Illuminate\\Contracts\\Database\\Eloquent\\CastsAttributes {}',
        'CountsViews' => "trait CountsViews\n{\n    public function initializeCountsViews(): void\n    {\n        \$this->mergeCasts(['views' => 'integer']);\n    }\n}",
        'Post' => <<<'PHP'
            /**
             * @property Carbon $published_at
             * @property Status $status
             * @property int $views
             * @property string $price
             * @property float $rating
             * @property bool $flag
             */
            class Post extends Model
            {
                use CountsViews;

                protected function casts(): array
                {
                    return [
                        'published_at' => 'datetime',
                        'status' => Status::class,
                        'price' => MoneyCast::class,
                        'rating' => $this->ratingCast(),
                        'flag' => 'boolen',
                    ];
                }

                private function ratingCast(): string
                {
                    return implode('', ['flo', 'at']);
                }
            }
            PHP,
    ]))->toBe([
        'app/Models/Post.php:11: posts.published_at is nullable, but App\Models\Post declares @property Carbon $published_at: '
            . 'PHPStan and IDEs take the attribute for never null and miss the code that breaks on NULL. (database/migrations/2025_01_01_000000_create_tables.php:10)',
        'app/Models/Post.php:12: posts.status is nullable, but App\Models\Post declares @property Status $status: '
            . 'PHPStan and IDEs take the attribute for never null and miss the code that breaks on NULL. (database/migrations/2025_01_01_000000_create_tables.php:11)',
        'app/Models/Post.php:13: posts.views is nullable, but App\Models\Post declares @property int $views: '
            . 'PHPStan and IDEs take the attribute for never null and miss the code that breaks on NULL. (database/migrations/2025_01_01_000000_create_tables.php:12)',
        'nullable-column-property app/Models/Post.php:14: posts.price is not checked. '
            . 'Nexus does not read the get() of the cast App\Models\MoneyCast, which decides what NULL reads as.',
        'nullable-column-property app/Models/Post.php:16: posts.flag is not checked. Nexus does not know the cast boolen.',
        'nullable-column-property app/Models/Post.php:28: posts.rating is not checked. '
            . 'Cannot read the cast App\Models\Post gives rating: Nexus reads a string, a class or an array of those.',
    ]);
});

it('notes the columns it cannot check when the model changes its casts at runtime', function (): void {
    $schema = "        Schema::create('posts', function (Blueprint \$table) {\n            \$table->string('summary')->nullable();\n        });";

    expect(checkNullableProperties($schema, [
        'Post' => <<<'PHP'
            /**
             * @property string $summary
             */
            class Post extends Model
            {
                public function useStringSummary(): void
                {
                    $this->casts['summary'] = 'string';
                }
            }
            PHP,
    ]))->toBe([
        'nullable-column-property app/Models/Post.php:17: posts.summary is not checked. '
            . 'App\Models\Post::useStringSummary() writes the casts property of a model, which Nexus does not follow.',
    ]);
});

it('notes the columns it cannot check when a doc comment is too deep to read, without crashing on it', function (): void {
    $schema = "        Schema::create('posts', function (Blueprint \$table) {\n            \$table->string('summary')->nullable();\n            \$table->string('title')->nullable();\n        });";
    $type = str_repeat('(string|', 5_000) . 'string' . str_repeat(')', 5_000);

    expect(checkNullableProperties($schema, [
        'Content' => "/**\n * @property {$type} \$title\n */\nabstract class Content extends Model {}",
        'Post' => "/**\n * @property ?string \$summary\n */\nclass Post extends Content {}",
    ]))->toBe([
        'nullable-column-property app/Models/Content.php:10: posts.summary is not checked. '
            . 'Cannot read the doc comment of App\\Models\\Content: it nests brackets more than 64 levels deep, so Nexus does not parse it.',
        'nullable-column-property app/Models/Content.php:10: posts.title is not checked. '
            . 'Cannot read the doc comment of App\\Models\\Content: it nests brackets more than 64 levels deep, so Nexus does not parse it.',
    ]);
});

it('notes instead of a finding the columns of a model that reads its attributes its own way', function (): void {
    $schema = "        Schema::create('posts', function (Blueprint \$table) {\n            \$table->string('title')->nullable();\n            \$table->string('slug')->nullable();\n        });";

    expect(checkNullableProperties($schema, [
        'Post' => "/**\n * @property string \$title\n * @property ?string \$slug\n */\nclass Post extends Model\n{\n    use \\Spatie\\Translatable\\HasTranslations;\n}",
    ]))->toBe([
        'nullable-column-property app/Models/Post.php:14: posts.title is not checked. '
            . 'App\Models\Post uses Spatie\Translatable\HasTranslations, a trait outside the project that Nexus does not read, which may change how the model reads its attributes.',
    ]);
});

it('notes the columns whose @property type it cannot tell about', function (): void {
    $schema = "        Schema::create('posts', function (Blueprint \$table) {\n            \$table->string('status')->nullable();\n        });";

    expect(checkNullableProperties($schema, [
        'Post' => "/**\n * @phpstan-type Status 'draft'|'published'|null\n * @property Status \$status\n */\nclass Post extends Model {}",
    ]))->toBe([
        'nullable-column-property app/Models/Post.php:12: posts.status is not checked. '
            . 'Nexus cannot tell whether Status, which App\Models\Post declares for $status, includes null: a type alias, a template, a constant or an offset decides it.',
    ]);
});

it('holds the @property tags of a resource against the nullable columns of the model it wraps', function (string $resource, array $expected): void {
    $schema = "        Schema::create('posts', function (Blueprint \$table) {\n            \$table->id();\n            \$table->string('summary')->nullable();\n            \$table->string('title');\n        });";

    expect(checkNullableProperties($schema, ['Post' => 'class Post extends Model {}', 'PostResource' => $resource]))->toBe($expected);
})->with([
    'a tag that declares the column never null' => [
        "/**\n * @mixin Post\n * @property string \$summary\n * @property string \$title\n */\nclass PostResource extends \\Illuminate\\Http\\Resources\\Json\\JsonResource {}",
        ['app/Models/PostResource.php:12: posts.summary is nullable, but App\Models\PostResource declares @property string $summary for what it reads from App\Models\Post: '
            . 'PHPStan and IDEs take the attribute for never null and miss the code that breaks on NULL. (database/migrations/2025_01_01_000000_create_tables.php:11)'],
    ],
    'a tag that allows null' => [
        "/**\n * @mixin Post\n * @property string|null \$summary\n */\nclass PostResource extends \\Illuminate\\Http\\Resources\\Json\\JsonResource {}",
        [],
    ],
    'a property the resource declares itself' => [
        "/**\n * @mixin Post\n * @property string \$summary\n */\nclass PostResource extends \\Illuminate\\Http\\Resources\\Json\\JsonResource\n{\n    public string \$summary = 'Short';\n}",
        [],
    ],
    'a resource no model is tied to' => [
        "/**\n * @property string \$summary\n */\nclass PostResource extends \\Illuminate\\Http\\Resources\\Json\\JsonResource {}",
        [],
    ],
    'a resource that passes reads on its own way' => [
        "/**\n * @mixin Post\n * @property string \$summary\n */\nclass PostResource extends \\Illuminate\\Http\\Resources\\Json\\JsonResource\n{\n    public function __get(\$key)\n    {\n        return '';\n    }\n}",
        ['nullable-column-property app/Models/PostResource.php:16: posts.summary is not checked in App\Models\PostResource. '
            . 'App\Models\PostResource::__get() decides what the resource reads from what it wraps, which Nexus does not follow.'],
    ],
]);

it('reports a tag that resources share through a parent once', function (): void {
    $schema = "        Schema::create('posts', function (Blueprint \$table) {\n            \$table->id();\n            \$table->string('summary')->nullable();\n        });";

    expect(checkNullableProperties($schema, [
        'Post' => 'class Post extends Model {}',
        'BaseResource' => "/**\n * @property string \$summary\n */\nabstract class BaseResource extends \\Illuminate\\Http\\Resources\\Json\\JsonResource {}",
        'PostResource' => "/**\n * @mixin Post\n */\nclass PostResource extends BaseResource {}",
        'PostSummary' => "/**\n * @mixin Post\n */\nclass PostSummary extends BaseResource {}",
    ]))->toBe([
        'app/Models/BaseResource.php:11: posts.summary is nullable, but App\Models\BaseResource declares @property string $summary for what it reads from App\Models\Post: '
            . 'PHPStan and IDEs take the attribute for never null and miss the code that breaks on NULL. (database/migrations/2025_01_01_000000_create_tables.php:11)',
    ]);
});

it('notes a nullable column that raw SQL may change after it is defined', function (): void {
    $schema = "        Schema::create('posts', function (Blueprint \$table) {\n            \$table->id();\n            \$table->string('summary')->nullable();\n        });\n"
        . "        DB::statement('ALTER TABLE posts MODIFY summary VARCHAR(255) NOT NULL');";

    expect(checkNullableProperties($schema, ['Post' => "/**\n * @property string \$summary\n */\nclass Post extends Model {}"]))->toBe([
        'nullable-column-property database/migrations/2025_01_01_000000_create_tables.php:13: posts.summary is not checked. '
            . 'A migration changes its table after it is defined, at database/migrations/2025_01_01_000000_create_tables.php:13, in a way Nexus could not read, so it may not be nullable any more.',
    ]);
});
