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
function checkNullableAccessors(string $schema, array $models): array
{
    return checkProject($schema, $models, 'nullable-column-accessor');
}

it('finds an accessor that cannot take the null of the column it reads', function (): void {
    $schema = "        Schema::create('posts', function (Blueprint \$table) {\n            \$table->id();\n            \$table->string('summary')->nullable();\n            \$table->string('title');\n        });";

    expect(checkNullableAccessors($schema, [
        'Post' => "class Post extends Model\n{\n    public function getSummaryAttribute(string \$value) {}\n\n    public function getTitleAttribute(string \$value) {}\n}",
    ]))->toBe([
        'app/Models/Post.php:12: posts.summary is nullable, but the accessor App\Models\Post::getSummaryAttribute() takes it as string: '
            . 'reading the attribute where the column is NULL throws a TypeError. (database/migrations/2025_01_01_000000_create_tables.php:11)',
    ]);
});

it('finds the accessor a parent shares once for each nullable column it reads, however many models share the table', function (): void {
    $schema = "        Schema::create('posts', function (Blueprint \$table) {\n            \$table->string('slug')->nullable();\n        });\n"
        . "        Schema::create('pages', function (Blueprint \$table) {\n            \$table->string('slug')->nullable();\n        });";

    expect(checkNullableAccessors($schema, [
        'Content' => "abstract class Content extends Model\n{\n    protected function slug(): Attribute\n    {\n        return Attribute::make(get: fn (string \$value) => \$value);\n    }\n}",
        'Post' => 'class Post extends Content {}',
        'Page' => 'class Page extends Content {}',
        'Article' => "class Article extends Content\n{\n    protected \$table = 'posts';\n}",
    ]))->toBe([
        'app/Models/Content.php:14: pages.slug is nullable, but the accessor App\Models\Content::slug() takes it as string: '
            . 'reading the attribute where the column is NULL throws a TypeError. (database/migrations/2025_01_01_000000_create_tables.php:13)',
        'app/Models/Content.php:14: posts.slug is nullable, but the accessor App\Models\Content::slug() takes it as string: '
            . 'reading the attribute where the column is NULL throws a TypeError. (database/migrations/2025_01_01_000000_create_tables.php:10)',
    ]);
});

it('takes the nullability the last migration of a column leaves', function (): void {
    $schema = "        Schema::create('posts', function (Blueprint \$table) {\n            \$table->string('summary')->nullable();\n            \$table->string('title');\n        });\n"
        . "        Schema::table('posts', function (Blueprint \$table) {\n            \$table->string('summary')->nullable(false)->change();\n            \$table->string('title')->nullable()->change();\n        });";

    expect(checkNullableAccessors($schema, [
        'Post' => "class Post extends Model\n{\n    public function getSummaryAttribute(string \$value) {}\n\n    public function getTitleAttribute(string \$value) {}\n}",
    ]))->toBe([
        'app/Models/Post.php:14: posts.title is nullable, but the accessor App\Models\Post::getTitleAttribute() takes it as string: '
            . 'reading the attribute where the column is NULL throws a TypeError. (database/migrations/2025_01_01_000000_create_tables.php:15)',
    ]);
});

it('counts the timestamps Laravel creates as nullable', function (): void {
    $schema = "        Schema::create('posts', function (Blueprint \$table) {\n            \$table->id();\n            \$table->timestamps();\n        });";

    expect(checkNullableAccessors($schema, [
        'Post' => "class Post extends Model\n{\n    protected function createdAt(): Attribute\n    {\n        return Attribute::get(fn (string \$value) => Carbon::parse(\$value));\n    }\n}",
    ]))->toBe([
        'app/Models/Post.php:14: posts.created_at is nullable, but the accessor App\Models\Post::createdAt() takes it as string: '
            . 'reading the attribute where the column is NULL throws a TypeError. (database/migrations/2025_01_01_000000_create_tables.php:11)',
    ]);
});

it('notes the accessor it cannot read, and checks nothing for a model without a known table', function (): void {
    $schema = "        Schema::create('posts', function (Blueprint \$table) {\n            \$table->string('summary')->nullable();\n        });";

    expect(checkNullableAccessors($schema, [
        'Post' => "class Post extends Model\n{\n    protected function summary(): Attribute\n    {\n        return Attribute::make(get: \$this->format(...));\n    }\n}",
        'Draft' => "class Draft extends Model\n{\n    public function getSummaryAttribute(string \$value) {}\n}",
    ]))->toBe([
        'nullable-column-accessor app/Models/Post.php:12: posts.summary is not checked. Nexus cannot read what the accessor App\Models\Post::summary() takes: '
            . 'it reads a getter that is a closure passed to Attribute::make(), Attribute::get() or new Attribute() in the only return statement of the method, at its end.',
    ]);
});

it('notes instead of a finding the columns of a model that reads its attributes its own way', function (): void {
    $schema = "        Schema::create('posts', function (Blueprint \$table) {\n            \$table->string('summary')->nullable();\n        });";

    expect(checkNullableAccessors($schema, [
        'Content' => "abstract class Content extends Model\n{\n    public function getAttributeValue(\$key): mixed\n    {\n        return parent::getAttributeValue(\$key) ?? '';\n    }\n}",
        'Post' => "class Post extends Content\n{\n    public function getSummaryAttribute(string \$value) {}\n}",
    ]))->toBe([
        'nullable-column-accessor app/Models/Content.php:12: posts.summary is not checked. '
            . 'App\Models\Content::getAttributeValue() changes how the model reads its attributes, which Nexus does not follow.',
    ]);
});

it('notes a nullable column that raw SQL may change after it is defined', function (): void {
    $schema = "        Schema::create('posts', function (Blueprint \$table) {\n            \$table->id();\n            \$table->string('summary')->nullable();\n        });\n"
        . "        DB::statement('ALTER TABLE posts MODIFY summary VARCHAR(255) NOT NULL');";

    expect(checkNullableAccessors($schema, ['Post' => "class Post extends Model\n{\n    public function getSummaryAttribute(string \$value) {}\n}"]))->toBe([
        'nullable-column-accessor database/migrations/2025_01_01_000000_create_tables.php:13: posts.summary is not checked. '
            . 'A migration changes its table after it is defined, at database/migrations/2025_01_01_000000_create_tables.php:13, in a way Nexus could not read, so it may not be nullable any more.',
    ]);
});
