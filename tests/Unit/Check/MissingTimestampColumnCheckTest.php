<?php

declare(strict_types=1);

/**
 * posts with both timestamp columns, tags with none, notes with created_at alone, logs, which a
 * statement Nexus does not replay may change, and events, whose timestamps go under other
 * names.
 */
const TIMESTAMP_COLUMNS_SCHEMA = <<<'PHP'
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
            Schema::create('logs', function (Blueprint $table) {
                $table->id();
            });
            DB::statement('ALTER TABLE logs ADD COLUMN created_at TIMESTAMP NULL');
            Schema::create('events', function (Blueprint $table) {
                $table->id();
                $table->timestamp('made_at')->nullable();
                $table->timestamp('changed_at')->nullable();
            });
    PHP;

/**
 * Runs the timestamp check on a project of {@see TIMESTAMP_COLUMNS_SCHEMA} and the models.
 *
 * @param array<string, string> $models as modelFiles() takes them
 *
 * @return list<string> as checkProject() gives them
 */
function checkTimestampColumns(array $models): array
{
    return checkProject(TIMESTAMP_COLUMNS_SCHEMA, $models, 'missing-timestamp-column');
}

it('finds the timestamp columns a model sets and its table does not have', function (): void {
    expect(checkTimestampColumns([
        'Post' => 'class Post extends Model {}',
        'Tag' => 'class Tag extends Model {}',
        'Note' => 'class Note extends Model {}',
    ]))->toBe([
        'app/Models/Note.php:10: notes has no column updated_at, but App\Models\Note uses timestamps: Eloquent sets updated_at on every insert and update, '
            . 'which fails on the missing column. (database/migrations/2025_01_01_000000_create_tables.php:18)',
        'app/Models/Tag.php:10: tags has no column created_at, but App\Models\Tag uses timestamps: Eloquent sets created_at on every insert, '
            . 'which fails on the missing column. (database/migrations/2025_01_01_000000_create_tables.php:14)',
        'app/Models/Tag.php:10: tags has no column updated_at, but App\Models\Tag uses timestamps: Eloquent sets updated_at on every insert and update, '
            . 'which fails on the missing column. (database/migrations/2025_01_01_000000_create_tables.php:14)',
    ]);
});

it('finds nothing where the model sets no column its table lacks', function (array $models): void {
    expect(checkTimestampColumns($models))->toBe([]);
})->with([
    'timestamps turned off' => [['Tag' => "class Tag extends Model\n{\n    public \$timestamps = false;\n}"]],
    'no column for updates' => [['Note' => "class Note extends Model\n{\n    public const UPDATED_AT = null;\n}"]],
    'columns under other names' => [['Event' => "class Event extends Model\n{\n    public const CREATED_AT = 'made_at';\n\n    public const UPDATED_AT = 'changed_at';\n}"]],
    'a table no migration creates' => [['Comment' => 'class Comment extends Model {}']],
    'a pivot model' => [['Tag' => 'class Tag extends \\Illuminate\\Database\\Eloquent\\Relations\\Pivot {}']],
]);

it('names the column the constant of the model names', function (): void {
    expect(checkTimestampColumns(['Post' => "class Post extends Model\n{\n    public const UPDATED_AT = 'modified_at';\n}"]))->toBe([
        'app/Models/Post.php:10: posts has no column modified_at, but App\Models\Post uses timestamps: Eloquent sets modified_at on every insert and update, '
            . 'which fails on the missing column. (database/migrations/2025_01_01_000000_create_tables.php:9)',
    ]);
});

it('notes a missing column where Nexus cannot tell that saving fails', function (array $models, array $notices): void {
    expect(checkTimestampColumns($models))->toBe($notices);
})->with([
    'a table changed by SQL Nexus does not replay' => [
        ['Log' => 'class Log extends Model {}'],
        [
            'missing-timestamp-column app/Models/Log.php:10: logs.created_at is not checked. Nexus could not read every change the migrations make to logs, '
                . 'at database/migrations/2025_01_01_000000_create_tables.php:26 for one, so the table may have columns it does not know.',
            'missing-timestamp-column app/Models/Log.php:10: logs.updated_at is not checked. Nexus could not read every change the migrations make to logs, '
                . 'at database/migrations/2025_01_01_000000_create_tables.php:26 for one, so the table may have columns it does not know.',
        ],
    ],
    'a $timestamps Nexus cannot read' => [
        ['Tag' => "class Tag extends Model\n{\n    public \$timestamps = \\Domain\\Settings::STAMPED;\n}"],
        [
            'missing-timestamp-column app/Models/Tag.php:12: tags.created_at is not checked. Cannot read the $timestamps of App\Models\Tag: Nexus reads true or false.',
            'missing-timestamp-column app/Models/Tag.php:12: tags.updated_at is not checked. Cannot read the $timestamps of App\Models\Tag: Nexus reads true or false.',
        ],
    ],
    'a save() of the model' => [
        ['Note' => "class Note extends Model\n{\n    public function save(array \$options = []): bool\n    {\n        return parent::save(\$options);\n    }\n}"],
        ['missing-timestamp-column app/Models/Note.php:12: notes.updated_at is not checked. App\Models\Note::save() changes how the model stamps its attributes, which Nexus does not follow.'],
    ],
    'a table name Nexus assumes' => [
        ['Tag' => "class Tag extends Model\n{\n    public function getTable(): string\n    {\n        return 'posts';\n    }\n}"],
        [
            'missing-timestamp-column app/Models/Tag.php:12: tags.created_at is not checked. Model App\Models\Tag overrides getTable(), which Nexus does not run; it assumes the table tags.',
            'missing-timestamp-column app/Models/Tag.php:12: tags.updated_at is not checked. Model App\Models\Tag overrides getTable(), which Nexus does not run; it assumes the table tags.',
        ],
    ],
]);
