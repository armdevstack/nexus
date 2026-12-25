<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;

/**
 * posts with both timestamp columns, tags with none and notes with created_at alone.
 */
const TIMESTAMP_CONFORMANCE_SCHEMA = <<<'PHP'
            Schema::create('posts', function (Blueprint $table) {
                $table->id();
                $table->string('title')->nullable();
                $table->timestamps();
            });
            Schema::create('tags', function (Blueprint $table) {
                $table->id();
                $table->string('title')->nullable();
            });
            Schema::create('notes', function (Blueprint $table) {
                $table->id();
                $table->string('title')->nullable();
                $table->timestamp('created_at')->nullable();
            });
    PHP;

/**
 * Inserts a Post of the case into the real database, then updates it.
 *
 * @param array<string, string> $sources as modelFiles() takes them
 *
 * @return string|null the error of the database when a save fails, null when both pass
 */
function stampErrorForReal(array $sources): ?string
{
    try {
        withRealDatabase(TIMESTAMP_CONFORMANCE_SCHEMA, static function () use ($sources): void {
            $post = conformanceModel($sources, 'MissingTimestampColumn');
            $post->setAttribute('title', 'A title')->save();
            $post->setAttribute('title', 'Another title')->save();
        });
    } catch (QueryException $exception) {
        return $exception->getMessage();
    }

    return null;
}

it('reports a timestamp column exactly where saving the model fails on the real database', function (array $sources, array $columns): void {
    $findings = array_values(array_filter(
        checkProject(TIMESTAMP_CONFORMANCE_SCHEMA, $sources, 'missing-timestamp-column'),
        static fn(string $reported): bool => str_starts_with($reported, 'app/'),
    ));
    $error = stampErrorForReal($sources);

    // The database names the first missing column it meets, so it must be one Nexus reports.
    $named = array_filter($columns, static fn(string $column): bool => str_contains((string) $error, " {$column}"));

    expect(array_map(static fn(string $finding): string => rtrim(explode(' ', explode(' has no column ', $finding)[1])[0], ','), $findings))->toBe($columns)
        ->and($error === null)->toBe($columns === [])
        ->and($named !== [])->toBe($columns !== []);
})->with([
    'a table with both columns' => [['Post' => 'class Post extends Model {}'], []],
    'a table with neither column' => [['Post' => "class Post extends Model\n{\n    protected \$table = 'tags';\n}"], ['created_at', 'updated_at']],
    'a table with created_at alone' => [['Post' => "class Post extends Model\n{\n    protected \$table = 'notes';\n}"], ['updated_at']],
    'a table with created_at alone and no column for updates' => [
        ['Post' => "class Post extends Model\n{\n    protected \$table = 'notes';\n\n    public const UPDATED_AT = null;\n}"],
        [],
    ],
    'timestamps turned off' => [['Post' => "class Post extends Model\n{\n    protected \$table = 'tags';\n\n    public \$timestamps = false;\n}"], []],
    'timestamps turned off by an attribute' => [
        ['Post' => "#[\\Illuminate\\Database\\Eloquent\\Attributes\\WithoutTimestamps]\nclass Post extends Model\n{\n    protected \$table = 'tags';\n}"],
        [],
    ],
    'a column the table does not have under that name' => [
        ['Post' => "class Post extends Model\n{\n    public const CREATED_AT = 'made_at';\n}"],
        ['made_at'],
    ],
    'timestamps of a parent' => [
        ['Post' => "class Post extends Content\n{\n    protected \$table = 'tags';\n}", 'Content' => "abstract class Content extends Model\n{\n    public const CREATED_AT = null;\n}"],
        ['updated_at'],
    ],
]);
