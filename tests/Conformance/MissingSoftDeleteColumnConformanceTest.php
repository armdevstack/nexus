<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;

/**
 * posts with deleted_at, and tags with archived_at instead.
 */
const SOFT_DELETE_CONFORMANCE_SCHEMA = <<<'PHP'
            Schema::create('posts', function (Blueprint $table) {
                $table->id();
                $table->softDeletes();
            });
            Schema::create('tags', function (Blueprint $table) {
                $table->id();
                $table->timestamp('archived_at')->nullable();
            });
    PHP;

/**
 * Queries the Post of the case on the real database, as `Post::all()` does.
 *
 * @param array<string, string> $sources as modelFiles() takes them
 *
 * @return string|null the error of the database when the query fails, null when it passes
 */
function queryErrorForReal(array $sources): ?string
{
    try {
        withRealDatabase(SOFT_DELETE_CONFORMANCE_SCHEMA, static fn(): mixed => conformanceModel($sources, 'MissingSoftDeleteColumn')->newQuery()->get());
    } catch (QueryException $exception) {
        return $exception->getMessage();
    }

    return null;
}

it('reports a soft delete column exactly where querying the model fails on the real database', function (array $sources, ?string $column): void {
    $findings = array_values(array_filter(
        checkProject(SOFT_DELETE_CONFORMANCE_SCHEMA, $sources, 'missing-soft-delete-column'),
        static fn(string $reported): bool => str_starts_with($reported, 'app/'),
    ));
    $error = queryErrorForReal($sources);

    expect($findings)->toHaveCount($column === null ? 0 : 1)
        ->and($findings)->each->toContain(" has no column {$column},")
        ->and($error === null ? null : str_contains($error, "no such column: {$column}") || str_contains($error, ".{$column}"))->toBe($column === null ? null : true);
})->with([
    'a table with the column' => [['Post' => "class Post extends Model\n{\n    use \\Illuminate\\Database\\Eloquent\\SoftDeletes;\n}"], null],
    'a table without it' => [['Post' => "class Post extends Model\n{\n    use \\Illuminate\\Database\\Eloquent\\SoftDeletes;\n\n    protected \$table = 'tags';\n}"], 'deleted_at'],
    'a table without it and no SoftDeletes' => [['Post' => "class Post extends Model\n{\n    protected \$table = 'tags';\n}"], null],
    'the column the model names' => [
        ['Post' => "class Post extends Model\n{\n    use \\Illuminate\\Database\\Eloquent\\SoftDeletes;\n\n    protected \$table = 'tags';\n\n    public const DELETED_AT = 'archived_at';\n}"],
        null,
    ],
    'a name the table does not have' => [
        ['Post' => "class Post extends Model\n{\n    use \\Illuminate\\Database\\Eloquent\\SoftDeletes;\n\n    public const DELETED_AT = 'archived_at';\n}"],
        'archived_at',
    ],
    'the trait of a parent' => [
        ['Post' => "class Post extends Content\n{\n    protected \$table = 'tags';\n}", 'Content' => "abstract class Content extends Model\n{\n    use \\Illuminate\\Database\\Eloquent\\SoftDeletes;\n}"],
        'deleted_at',
    ],
]);
