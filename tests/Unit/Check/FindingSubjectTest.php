<?php

declare(strict_types=1);

use Nexus\Check\Finding;

/**
 * Runs the checks on the project and gives each finding as its check, its file and its
 * subject.
 *
 * @return list<string>
 */
function findingSubjects(string $root): array
{
    $result = services()->checker()->check(services()->checkAnalyzer()->analyze(services()->projectLoader()->load($root)));

    return array_map(static fn(Finding $finding): string => "{$finding->check} {$finding->location->file}: {$finding->subject}", $result->findings);
}

it('names what each finding is about by the column and the code, without lines or wording', function (): void {
    expect(findingSubjects(fixturePath('library')))->toBe([
        'nullable-column-property app/Http/Resources/AuthorResource.php: authors.website App\Http\Resources\AuthorResource $website',
        'dropped-column-resource app/Http/Resources/AuthorResource.php: authors.joined_at App\Http\Resources\AuthorResource joined_at App\Models\Author',
        'nullable-column-property app/Models/Author.php: authors.website App\Models\Author $website',
        'dropped-column-fillable app/Models/Author.php: authors.bio App\Models\Author bio',
        'dropped-column-default app/Models/Author.php: authors.bio App\Models\Author bio $attributes',
        'renamed-column-cast app/Models/Author.php: authors.joined_at App\Models\Author joined_at',
        'nullable-column-accessor app/Models/Book.php: books.isbn App\Models\Book::isbn()',
        'nullable-column-accessor app/Models/Concerns/HasPublicationDate.php: books.published_on App\Models\Concerns\HasPublicationDate::publishedOn()',
        'missing-timestamp-column app/Models/Genre.php: genres.updated_at App\Models\Genre',
    ]);
});

it('names the soft delete column a table lacks and the model', function (): void {
    $root = temporaryProject([
        'database/migrations/2025_01_01_000000_create_posts_table.php' => "<?php\n\nuse Illuminate\\Database\\Schema\\Blueprint;\nuse Illuminate\\Support\\Facades\\Schema;\n\n"
            . "return new class {\n    public function up(): void\n    {\n        Schema::create('posts', function (Blueprint \$table) {\n            \$table->id();\n            \$table->timestamps();\n        });\n    }\n};\n",
        ...modelFiles(['Post' => "class Post extends Model\n{\n    use \\Illuminate\\Database\\Eloquent\\SoftDeletes;\n}"]),
    ]);

    try {
        expect(findingSubjects($root))->toBe(['missing-soft-delete-column app/Models/Post.php: posts.deleted_at App\Models\Post']);
    } finally {
        removeDirectory($root);
    }
});

it('names the relation key a table lacks and the relation', function (): void {
    $root = temporaryProject([
        'database/migrations/2025_01_01_000000_create_posts_table.php' => "<?php\n\nuse Illuminate\\Database\\Schema\\Blueprint;\nuse Illuminate\\Support\\Facades\\Schema;\n\n"
            . "return new class {\n    public function up(): void\n    {\n        Schema::create('posts', function (Blueprint \$table) {\n            \$table->id();\n            \$table->timestamps();\n        });\n    }\n};\n",
        ...modelFiles(['Post' => "class Post extends Model\n{\n    public function parent(): BelongsTo\n    {\n        return \$this->belongsTo(self::class);\n    }\n}"]),
    ]);

    try {
        expect(findingSubjects($root))->toBe(['missing-relation-key-column app/Models/Post.php: posts.parent_id App\\Models\\Post::parent()']);
    } finally {
        removeDirectory($root);
    }
});
