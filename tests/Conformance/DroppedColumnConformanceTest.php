<?php

declare(strict_types=1);

use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\MissingAttributeException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

/**
 * Fills a Post of the case with a value for each attribute and saves it on the real database,
 * as `Post::create($input)` does.
 *
 * @param array<string, string> $sources as modelFiles() takes them
 * @param list<string> $attributes the attributes the input holds
 *
 * @return string|null the error of the database when saving fails, null when it saves
 */
function saveErrorForReal(array $sources, array $attributes): ?string
{
    try {
        withRealDatabase(DROPPED_COLUMNS_SCHEMA, static fn(): bool => conformanceModel($sources, 'DroppedColumns')->fill(array_fill_keys($attributes, 'value'))->save());
    } catch (QueryException $exception) {
        return $exception->getMessage();
    }

    return null;
}

/**
 * Loads a row of the real database into a Post of the case and reads `state`, the column
 * `status` was renamed to, which holds a date and time.
 *
 * @param array<string, string> $sources as modelFiles() takes them
 *
 * @return bool whether Eloquent casts `status` and still gives `state` as the database returns
 *              it, with no accessor in between
 */
function leavesCastBehindForReal(array $sources): bool
{
    return withRealDatabase(DROPPED_COLUMNS_SCHEMA, static function (Connection $connection) use ($sources): bool {
        $connection->table('posts')->insert(['state' => '2026-01-01 10:00:00']);
        $post = conformanceModel($sources, 'DroppedColumns')->newQueryWithoutScopes()->firstOrFail();

        return $post->hasCast('status')
            && ! $post->hasGetMutator('state')
            && ! $post->hasAttributeMutator('state')
            && $post->getAttribute('state') === '2026-01-01 10:00:00';
    });
}

/**
 * Loads a row of the real database into a Post of the case and turns it into an array through
 * its PostResource, while Model::preventAccessingMissingAttributes() is on, as tests in
 * development run.
 *
 * @param array<string, string> $sources as modelFiles() takes them
 *
 * @return string|null the attribute Eloquent reports missing; null when none is
 */
function missingResourceAttributeForReal(array $sources): ?string
{
    return withRealDatabase(DROPPED_COLUMNS_SCHEMA, static function (Connection $connection) use ($sources): ?string {
        $connection->table('posts')->insert(['title' => 'A title', 'state' => 'draft', 'abstract' => 'An abstract']);
        $post = conformanceModel($sources, 'DroppedColumns')->newQuery()->firstOrFail();
        $resource = substr($post::class, 0, (int) strrpos($post::class, '\\')) . '\PostResource';
        Model::preventAccessingMissingAttributes();

        try {
            new $resource($post)->toArray(Request::create('/'));
        } catch (MissingAttributeException $exception) {
            return preg_match('/^The attribute \[(.+?)\]/', $exception->getMessage(), $match) === 1 ? $match[1] : $exception->getMessage();
        } finally {
            Model::preventAccessingMissingAttributes(false);
        }

        return null;
    });
}

/**
 * Requires Nexus to report the column exactly when saving the case failed on it, and nothing
 * when the case saved. A notice says what Nexus does not follow, so only findings count.
 *
 * @param string $check the check that must report it
 * @param array<string, string> $sources as modelFiles() takes them
 * @param string|null $error what saving the case on the real database gave
 * @param string|null $column the column saving must fail on, null when it must save
 */
function expectSavingFailsWhereReported(string $check, array $sources, ?string $error, ?string $column): void
{
    $findings = array_values(array_filter(
        checkDroppedColumns($check, $sources),
        static fn(string $reported): bool => str_starts_with($reported, 'app/'),
    ));

    expect($findings)->toHaveCount($column === null ? 0 : 1)
        ->and($findings)->each->toContain($column === null ? '' : "posts.{$column} is ")
        ->and($error === null ? null : (str_contains($error, "no such column: {$column}") || str_contains($error, "has no column named {$column}")))
        ->toBe($column === null ? null : true);
}

it('reports a fillable attribute exactly where saving it fails on the real database', function (array $sources, array $attributes, ?string $column): void {
    expectSavingFailsWhereReported('dropped-column-fillable', $sources, saveErrorForReal($sources, $attributes), $column);
})->with([
    'a dropped column' => [['Post' => "class Post extends Model\n{\n    protected \$fillable = ['title', 'summary'];\n}"], ['title', 'summary'], 'summary'],
    'a renamed column' => [['Post' => "class Post extends Model\n{\n    protected \$fillable = ['status'];\n}"], ['status'], 'status'],
    'a dropped column in the #[Fillable] attribute' => [
        ['Post' => "#[\\Illuminate\\Database\\Eloquent\\Attributes\\Fillable('title', 'summary')]\nclass Post extends Model {}"],
        ['title', 'summary'],
        'summary',
    ],
    'a JSON path into a dropped column' => [['Post' => "class Post extends Model\n{\n    protected \$fillable = ['options->theme'];\n}"], ['options->theme'], 'options'],
    'columns the table has' => [['Post' => "class Post extends Model\n{\n    protected \$fillable = ['title', 'state', 'abstract'];\n}"], ['title', 'state', 'abstract'], null],
    'a getter, which leaves setting to Eloquent' => [
        ['Post' => "class Post extends Model\n{\n    protected \$fillable = ['summary'];\n\n    protected function summary(): Attribute\n    {\n        return Attribute::get(fn (\$value) => \$value);\n    }\n}"],
        ['summary'],
        'summary',
    ],
    'a cast of Eloquent' => [['Post' => "class Post extends Model\n{\n    protected \$fillable = ['summary'];\n\n    protected \$casts = ['summary' => 'string'];\n}"], ['summary'], 'summary'],
    'a cast class of Laravel' => [
        ['Post' => "class Post extends Model\n{\n    protected \$fillable = ['summary'];\n\n    protected \$casts = ['summary' => \\Illuminate\\Database\\Eloquent\\Casts\\AsStringable::class];\n}"],
        ['summary'],
        'summary',
    ],
    'a trait that merges a dropped column' => [
        [
            'Post' => "class Post extends Model\n{\n    use HasSummary;\n}",
            'HasSummary' => "trait HasSummary\n{\n    public function initializeHasSummary(): void\n    {\n        \$this->mergeFillable(['summary']);\n    }\n}",
        ],
        ['summary'],
        'summary',
    ],
    'a save() that moves attributes to another table' => [
        ['Post' => "class Post extends Model\n{\n    protected \$fillable = ['summary'];\n\n    public function save(array \$options = []): bool\n    {\n        unset(\$this->attributes['summary']);\n\n        return parent::save(\$options);\n    }\n}"],
        ['summary'],
        null,
    ],
    'a list a constructor replaces, which leaves the dropped column out' => [
        ['Post' => "class Post extends Model\n{\n    protected \$fillable = ['summary'];\n\n    public function __construct(array \$attributes = [])\n    {\n        parent::__construct(\$attributes);\n        \$this->fillable(['title']);\n    }\n}"],
        ['summary'],
        null,
    ],
    'a mutator that writes a column the table has' => [
        ['Post' => "class Post extends Model\n{\n    protected \$fillable = ['summary'];\n\n    public function setSummaryAttribute(\$value): void\n    {\n        \$this->attributes['abstract'] = \$value;\n    }\n}"],
        ['summary'],
        null,
    ],
]);

it('reports a default exactly where saving a new model fails on the real database', function (array $sources, ?string $column): void {
    expectSavingFailsWhereReported('dropped-column-default', $sources, saveErrorForReal($sources, []), $column);
})->with([
    'a dropped column' => [['Post' => "class Post extends Model\n{\n    protected \$attributes = ['title' => 'Untitled', 'summary' => ''];\n}"], 'summary'],
    'a renamed column' => [['Post' => "class Post extends Model\n{\n    protected \$attributes = ['status' => 'draft'];\n}"], 'status'],
    'a dropped JSON column' => [['Post' => "class Post extends Model\n{\n    protected \$attributes = ['options' => '{}'];\n}"], 'options'],
    'columns the table has' => [['Post' => "class Post extends Model\n{\n    protected \$attributes = ['title' => 'Untitled', 'state' => 'draft'];\n}"], null],
    'the defaults of a parent' => [
        ['Post' => 'class Post extends Content {}', 'Content' => "abstract class Content extends Model\n{\n    protected \$attributes = ['summary' => ''];\n}"],
        'summary',
    ],
    'a mutator, which a default does not go through' => [
        ['Post' => "class Post extends Model\n{\n    protected \$attributes = ['summary' => ''];\n\n    public function setSummaryAttribute(\$value): void\n    {\n        \$this->attributes['abstract'] = \$value;\n    }\n}"],
        'summary',
    ],
    'a cast class, which a default does not go through' => [
        [
            'Post' => "class Post extends Model\n{\n    protected \$attributes = ['summary' => ''];\n\n    protected \$casts = ['summary' => SummaryCast::class];\n}",
            'SummaryCast' => "class SummaryCast implements \\Illuminate\\Contracts\\Database\\Eloquent\\CastsAttributes\n{\n    public function get(\$model, string \$key, mixed \$value, array \$attributes): mixed\n    {\n        return \$attributes['abstract'] ?? null;\n    }\n\n"
                . "    public function set(\$model, string \$key, mixed \$value, array \$attributes): mixed\n    {\n        return ['abstract' => \$value];\n    }\n}",
        ],
        'summary',
    ],
    'a save() that removes the default' => [
        ['Post' => "class Post extends Model\n{\n    protected \$attributes = ['summary' => ''];\n\n    public function save(array \$options = []): bool\n    {\n        unset(\$this->attributes['summary']);\n\n        return parent::save(\$options);\n    }\n}"],
        null,
    ],
    'a default defaults() gives' => [
        ['Post' => "class Post extends Model\n{\n    use \\Illuminate\\Database\\Eloquent\\Concerns\\HasDefaultAttributes;\n\n    protected function defaults(): array\n    {\n        return ['summary' => ''];\n    }\n}"],
        'summary',
    ],
    'a defaults() Eloquent does not call, without HasDefaultAttributes' => [
        ['Post' => "class Post extends Model\n{\n    protected function defaults(): array\n    {\n        return ['summary' => ''];\n    }\n}"],
        null,
    ],
]);

it('reports a cast left on the old name exactly where Eloquent reads the new name uncast', function (array $sources, bool $left): void {
    $findings = array_values(array_filter(
        checkDroppedColumns('renamed-column-cast', $sources),
        static fn(string $reported): bool => str_starts_with($reported, 'app/'),
    ));

    expect(leavesCastBehindForReal($sources))->toBe($left)
        ->and($findings)->toHaveCount($left ? 1 : 0)
        ->and($findings)->each->toContain('posts.status is renamed to state');
})->with([
    'a cast left on the old name' => [['Post' => "class Post extends Model\n{\n    protected \$casts = ['status' => 'datetime'];\n}"], true],
    'a cast class of Laravel left on the old name' => [
        ['Post' => "class Post extends Model\n{\n    protected \$casts = ['status' => \\Illuminate\\Database\\Eloquent\\Casts\\AsStringable::class];\n}"],
        true,
    ],
    'a cast the casts() of a parent returns' => [
        ['Post' => 'class Post extends Content {}', 'Content' => "abstract class Content extends Model\n{\n    protected function casts(): array\n    {\n        return ['status' => 'datetime'];\n    }\n}"],
        true,
    ],
    'a cast a trait merges' => [
        [
            'Post' => "class Post extends Model\n{\n    use HasStatus;\n}",
            'HasStatus' => "trait HasStatus\n{\n    public function initializeHasStatus(): void\n    {\n        \$this->mergeCasts(['status' => 'datetime']);\n    }\n}",
        ],
        true,
    ],
    'a cast of a column that was dropped, not renamed' => [['Post' => "class Post extends Model\n{\n    protected \$casts = ['summary' => 'datetime'];\n}"], false],
    'the cast moved to the new name' => [['Post' => "class Post extends Model\n{\n    protected \$casts = ['state' => 'datetime'];\n}"], false],
    'casts of both names' => [['Post' => "class Post extends Model\n{\n    protected \$casts = ['status' => 'datetime', 'state' => 'datetime'];\n}"], false],
    'no casts' => [['Post' => 'class Post extends Model {}'], false],
    'a new name SoftDeletes casts' => [
        ['Post' => "class Post extends Model\n{\n    use \\Illuminate\\Database\\Eloquent\\SoftDeletes;\n\n    public const DELETED_AT = 'state';\n\n    protected \$casts = ['status' => 'datetime'];\n}"],
        false,
    ],
    'a new name timestamps read as a date' => [
        ['Post' => "class Post extends Model\n{\n    public const CREATED_AT = 'state';\n\n    protected \$casts = ['status' => 'datetime'];\n}"],
        false,
    ],
    'a cast of the new name that a trait merges' => [
        [
            'Post' => "class Post extends Model\n{\n    use HasState;\n\n    protected \$casts = ['status' => 'datetime'];\n}",
            'HasState' => "trait HasState\n{\n    public function initializeHasState(): void\n    {\n        \$this->mergeCasts(['state' => 'datetime']);\n    }\n}",
        ],
        false,
    ],
    'an accessor that makes the new name' => [
        ['Post' => "class Post extends Model\n{\n    protected \$casts = ['status' => 'datetime'];\n\n    protected function state(): Attribute\n    {\n        return Attribute::get(fn (\$value) => \$value);\n    }\n}"],
        false,
    ],
]);

it('reports a read of a resource exactly where Eloquent finds the attribute missing', function (array $sources, ?string $column): void {
    $sources = [
        'Post' => "class Post extends Model\n{\n    protected function abstractText(): Attribute\n    {\n        return Attribute::get(fn () => \$this->abstract);\n    }\n}",
        ...$sources,
    ];
    $findings = array_values(array_filter(
        checkDroppedColumns('dropped-column-resource', $sources),
        static fn(string $reported): bool => str_starts_with($reported, 'app/'),
    ));

    expect(missingResourceAttributeForReal($sources))->toBe($column)
        ->and($findings)->toHaveCount($column === null ? 0 : 1)
        ->and($findings)->each->toContain("posts.{$column} is ");
})->with([
    'a dropped column' => [['PostResource' => resourceReading("'summary' => \$this->summary")], 'summary'],
    'a renamed column' => [['PostResource' => resourceReading("'status' => \$this->status")], 'status'],
    'a dropped column, through the resource property' => [['PostResource' => resourceReading("'summary' => \$this->resource->summary")], 'summary'],
    'a dropped JSON column, as an element' => [['PostResource' => resourceReading("'options' => \$this['options']")], 'options'],
    'a dropped column, when it is not null' => [['PostResource' => resourceReading("'summary' => \$this->whenNotNull(\$this->summary)")], 'summary'],
    'columns the table has' => [['PostResource' => resourceReading("'title' => \$this->title, 'state' => \$this->state")], null],
    'an attribute an accessor makes' => [['PostResource' => resourceReading("'abstract' => \$this->abstractText")], null],
    'a dropped column with a cast of Eloquent' => [
        [
            'Post' => "class Post extends Model\n{\n    protected \$casts = ['summary' => 'string'];\n}",
            'PostResource' => resourceReading("'summary' => \$this->summary"),
        ],
        'summary',
    ],
    'a dropped column an accessor makes again' => [
        [
            'Post' => "class Post extends Model\n{\n    protected function summary(): Attribute\n    {\n        return Attribute::get(fn () => \$this->abstract);\n    }\n}",
            'PostResource' => resourceReading("'summary' => \$this->summary"),
        ],
        null,
    ],
    'a dropped column a parent resource reads' => [
        [
            'PostResource' => "/**\n * @mixin Post\n */\nclass PostResource extends BaseResource\n{\n    public function toArray(\\Illuminate\\Http\\Request \$request): array\n    {\n        return \$this->common();\n    }\n}",
            'BaseResource' => "abstract class BaseResource extends \\Illuminate\\Http\\Resources\\Json\\JsonResource\n{\n    protected function common(): array\n    {\n        return ['summary' => \$this->summary];\n    }\n}",
        ],
        'summary',
    ],
]);

it('reports no dropped column that raw SQL adds back, as saving on the real database shows', function (): void {
    $schema = <<<'PHP'
                Schema::create('posts', function (Blueprint $table) {
                    $table->id();
                    $table->string('location')->nullable();
                    $table->timestamps();
                });
                Schema::table('posts', fn (Blueprint $table) => $table->dropColumn('location'));
                DB::statement('ALTER TABLE posts ADD COLUMN location VARCHAR(255) NULL');
        PHP;
    $sources = ['Post' => "class Post extends Model\n{\n    protected \$fillable = ['location'];\n\n    protected \$attributes = ['location' => 'Yerevan'];\n}"];
    $saved = withRealDatabase($schema, static fn(): bool => conformanceModel($sources, 'DroppedColumns')->fill(['location' => 'Gyumri'])->save());

    expect($saved)->toBeTrue()
        ->and(array_filter(checkProject($schema, $sources), static fn(string $reported): bool => str_starts_with($reported, 'app/')))->toBe([])
        ->and(checkProject($schema, $sources, 'dropped-column-fillable'))->toBe([
            'dropped-column-fillable database/migrations/2025_01_01_000000_create_tables.php:15: posts.location is not checked. '
                . 'A migration changes its table after it went, at database/migrations/2025_01_01_000000_create_tables.php:15, in a way Nexus could not read, so it may be back.',
        ]);
});

it('reports no read a query gives the model, as real Eloquent and JsonResource show', function (string $query, string $relation, string $attribute): void {
    $schema = <<<'PHP'
                Schema::create('posts', function (Blueprint $table) {
                    $table->id();
                    $table->string('summary')->nullable();
                    $table->integer('comments_count')->default(0);
                });
                Schema::create('comments', function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('post_id');
                });
                Schema::table('posts', fn (Blueprint $table) => $table->dropColumn(['summary', 'comments_count']));
        PHP;
    $sources = [
        'Post' => "class Post extends Model\n{\n    {$relation}\n}",
        'Comment' => 'class Comment extends Model {}',
        'PostResource' => "/**\n * @mixin Post\n */\nclass PostResource extends \\Illuminate\\Http\\Resources\\Json\\JsonResource\n{\n"
            . "    public function toArray(\\Illuminate\\Http\\Request \$request): array\n    {\n        return ['{$attribute}' => \$this->{$attribute}];\n    }\n}",
        'PostList' => "class PostList\n{\n    public function index()\n    {\n        return PostResource::collection({$query});\n    }\n}",
    ];
    $read = withRealDatabase($schema, static function (Connection $connection) use ($sources, $attribute): mixed {
        $connection->table('posts')->insert(['id' => 1]);
        $connection->table('comments')->insert([['post_id' => 1], ['post_id' => 1]]);
        $post = conformanceModel($sources, 'DroppedColumns');
        $list = substr($post::class, 0, (int) strrpos($post::class, '\\')) . '\\PostList';
        Model::preventAccessingMissingAttributes();

        try {
            return new $list()->index()->toArray(Request::create('/'))[0][$attribute] ?? null;
        } finally {
            Model::preventAccessingMissingAttributes(false);
        }
    });

    $reported = checkDroppedColumns('dropped-column-resource', $sources);

    expect($read)->not->toBeNull()
        ->and(array_filter($reported, static fn(string $line): bool => str_starts_with($line, 'app/')))->toBe([])
        ->and($reported)->each->toContain("posts.{$attribute} is not checked in ");
})->with([
    'a count withCount() adds' => ["Post::withCount('comments')->get()", "public function comments(): \\Illuminate\\Database\\Eloquent\\Relations\\HasMany\n    {\n        return \$this->hasMany(Comment::class);\n    }", 'comments_count'],
    'a column a select adds' => ["Post::query()->select('*')->selectRaw(\"'Short' as summary\")->get()", '', 'summary'],
]);

/**
 * posts gets status and abstract; status is renamed to state, then to phase, and abstract to
 * excerpt, which a later migration drops.
 */
const RENAME_CHAIN_SCHEMA = <<<'PHP'
            Schema::create('posts', function (Blueprint $table) {
                $table->id();
                $table->string('status')->nullable();
                $table->string('abstract')->nullable();
            });
            Schema::table('posts', fn (Blueprint $table) => $table->renameColumn('status', 'state'));
            Schema::table('posts', fn (Blueprint $table) => $table->renameColumn('state', 'phase'));
            Schema::table('posts', fn (Blueprint $table) => $table->renameColumn('abstract', 'excerpt'));
            Schema::table('posts', fn (Blueprint $table) => $table->dropColumn('excerpt'));
    PHP;

it('names the column a chain of renames leads to, as the real database has it', function (string $check, string $declaration): void {
    $findings = array_map(
        static fn(string $line): string => substr($line, (int) strpos($line, ': posts.') + 2, (int) strpos($line, ', but') - (int) strpos($line, ': posts.') - 2),
        array_values(array_filter(
            checkProject(RENAME_CHAIN_SCHEMA, ['Post' => "class Post extends Model\n{\n    {$declaration}\n}"], $check),
            static fn(string $line): bool => str_starts_with($line, 'app/'),
        )),
    );
    $inserts = static fn(string $column): bool => withRealDatabase(RENAME_CHAIN_SCHEMA, static function (Connection $connection) use ($column): bool {
        try {
            return $connection->table('posts')->insert([$column => 'value']);
        } catch (QueryException) {
            return false;
        }
    });

    expect($findings)->toBe(['posts.abstract is renamed to excerpt, which a later migration drops', 'posts.state is renamed to phase', 'posts.status is renamed to phase'])
        ->and(array_map($inserts, ['phase', 'status', 'state', 'abstract', 'excerpt']))->toBe([true, false, false, false, false]);
})->with([
    'fillable' => ['dropped-column-fillable', "protected \$fillable = ['status', 'state', 'abstract', 'phase'];"],
    'defaults' => ['dropped-column-default', "protected \$attributes = ['status' => '', 'state' => '', 'abstract' => '', 'phase' => ''];"],
]);
