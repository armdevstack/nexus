<?php

declare(strict_types=1);

/**
 * posts with deleted_at, tags without it, and logs, which a statement Nexus does not replay
 * may change.
 */
const SOFT_DELETE_COLUMNS_SCHEMA = <<<'PHP'
            Schema::create('posts', function (Blueprint $table) {
                $table->id();
                $table->softDeletes();
            });
            Schema::create('tags', function (Blueprint $table) {
                $table->id();
                $table->timestamp('archived_at')->nullable();
            });
            Schema::create('logs', function (Blueprint $table) {
                $table->id();
            });
            DB::statement('ALTER TABLE logs ADD COLUMN deleted_at TIMESTAMP NULL');
    PHP;

/**
 * Runs the soft delete check on a project of {@see SOFT_DELETE_COLUMNS_SCHEMA} and the models.
 *
 * @param array<string, string> $models as modelFiles() takes them
 *
 * @return list<string> as checkProject() gives them
 */
function checkSoftDeleteColumns(array $models): array
{
    return checkProject(SOFT_DELETE_COLUMNS_SCHEMA, $models, 'missing-soft-delete-column');
}

it('finds a soft deleting model whose table has no column to filter on', function (): void {
    expect(checkSoftDeleteColumns([
        'Post' => "class Post extends Model\n{\n    use \\Illuminate\\Database\\Eloquent\\SoftDeletes;\n}",
        'Tag' => "class Tag extends Model\n{\n    use \\Illuminate\\Database\\Eloquent\\SoftDeletes;\n}",
    ]))->toBe([
        'app/Models/Tag.php:10: tags has no column deleted_at, but App\Models\Tag uses SoftDeletes: every query of the model asks for the rows where deleted_at is null, '
            . 'which fails on the missing column. (database/migrations/2025_01_01_000000_create_tables.php:13)',
    ]);
});

it('finds nothing where the table has the column, or the model does not soft delete', function (array $models): void {
    expect(checkSoftDeleteColumns($models))->toBe([]);
})->with([
    'no SoftDeletes' => [['Tag' => 'class Tag extends Model {}']],
    'the column the model names' => [['Tag' => "class Tag extends Model\n{\n    use \\Illuminate\\Database\\Eloquent\\SoftDeletes;\n\n    public const DELETED_AT = 'archived_at';\n}"]],
    'a table no migration creates' => [['Comment' => "class Comment extends Model\n{\n    use \\Illuminate\\Database\\Eloquent\\SoftDeletes;\n}"]],
]);

it('names the column the constant of the model names', function (): void {
    expect(checkSoftDeleteColumns(['Post' => "class Post extends Model\n{\n    use \\Illuminate\\Database\\Eloquent\\SoftDeletes;\n\n    public const DELETED_AT = 'archived_at';\n}"]))->toBe([
        'app/Models/Post.php:10: posts has no column archived_at, but App\Models\Post uses SoftDeletes: every query of the model asks for the rows where archived_at is null, '
            . 'which fails on the missing column. (database/migrations/2025_01_01_000000_create_tables.php:9)',
    ]);
});

it('notes a missing column where Nexus cannot tell that querying fails', function (array $models, array $notices): void {
    expect(checkSoftDeleteColumns($models))->toBe($notices);
})->with([
    'a table changed by SQL Nexus does not replay' => [
        ['Log' => "class Log extends Model\n{\n    use \\Illuminate\\Database\\Eloquent\\SoftDeletes;\n}"],
        ['missing-soft-delete-column app/Models/Log.php:10: logs.deleted_at is not checked. Nexus could not read every change the migrations make to logs, '
            . 'at database/migrations/2025_01_01_000000_create_tables.php:20 for one, so the table may have columns it does not know.'],
    ],
    'a constant Nexus cannot read' => [
        ['Tag' => "class Tag extends Model\n{\n    use \\Illuminate\\Database\\Eloquent\\SoftDeletes;\n\n    public const DELETED_AT = \\Domain\\Columns::DELETED;\n}"],
        ['missing-soft-delete-column app/Models/Tag.php:14: tags.deleted_at is not checked. Cannot read the constant App\Models\Tag::DELETED_AT: Nexus reads a string.'],
    ],
    'a model that names the column its own way' => [
        ['Tag' => "class Tag extends Model\n{\n    use \\Illuminate\\Database\\Eloquent\\SoftDeletes;\n\n    public function getDeletedAtColumn(): string\n    {\n        return 'archived_at';\n    }\n}"],
        ['missing-soft-delete-column app/Models/Tag.php:14: tags.deleted_at is not checked. App\Models\Tag::getDeletedAtColumn() changes how the model queries its attributes, which Nexus does not follow.'],
    ],
]);
