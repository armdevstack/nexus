<?php

declare(strict_types=1);

use Illuminate\Database\Connection;

/**
 * posts with a nullable summary and a title that is not.
 */
const NULLABLE_RESOURCE_SCHEMA = <<<'PHP'
            Schema::create('posts', function (Blueprint $table) {
                $table->id();
                $table->string('summary')->nullable();
                $table->string('title');
            });
    PHP;

/**
 * Loads a row whose summary is NULL into a Post of the case and reads `summary` through its
 * PostResource, as `$this->summary` in the resource does.
 *
 * @param array<string, string> $sources as modelFiles() takes them
 */
function resourceSummaryForReal(array $sources): mixed
{
    return withRealDatabase(NULLABLE_RESOURCE_SCHEMA, static function (Connection $connection) use ($sources): mixed {
        $connection->table('posts')->insert(['summary' => null, 'title' => 'A title']);
        $post = conformanceModel($sources, 'NullableResourceProperty')->newQuery()->firstOrFail();
        $resource = substr($post::class, 0, (int) strrpos($post::class, '\\')) . '\PostResource';

        return new $resource($post)->summary;
    });
}

/**
 * A resource tied to Post by its @mixin tag that declares `@property string $summary`.
 */
function resourceDeclaringSummary(string $body = ''): string
{
    return "/**\n * @mixin Post\n * @property string \$summary\n */\nclass PostResource extends \\Illuminate\\Http\\Resources\\Json\\JsonResource\n{\n{$body}\n}";
}

it('reports a @property of a resource exactly where the resource reads null', function (array $sources, bool $reported): void {
    $findings = array_values(array_filter(
        checkProject(NULLABLE_RESOURCE_SCHEMA, $sources, 'nullable-column-property'),
        static fn(string $reported): bool => str_starts_with($reported, 'app/Models/PostResource.php'),
    ));

    expect(resourceSummaryForReal($sources) === null)->toBe($reported)
        ->and($findings)->toHaveCount($reported ? 1 : 0);
})->with([
    'a nullable column' => [['Post' => 'class Post extends Model {}', 'PostResource' => resourceDeclaringSummary()], true],
    'a cast of Eloquent' => [
        ['Post' => "class Post extends Model\n{\n    protected \$casts = ['summary' => 'string'];\n}", 'PostResource' => resourceDeclaringSummary()],
        true,
    ],
    'a cast class of Laravel' => [
        ['Post' => "class Post extends Model\n{\n    protected \$casts = ['summary' => \\Illuminate\\Database\\Eloquent\\Casts\\AsStringable::class];\n}", 'PostResource' => resourceDeclaringSummary()],
        true,
    ],
    'an accessor that gives a string' => [
        ['Post' => "class Post extends Model\n{\n    protected function summary(): Attribute\n    {\n        return Attribute::get(fn (?string \$value) => \$value ?? '');\n    }\n}", 'PostResource' => resourceDeclaringSummary()],
        false,
    ],
    'a property of the resource itself' => [
        ['Post' => 'class Post extends Model {}', 'PostResource' => resourceDeclaringSummary("    public string \$summary = 'Short';")],
        false,
    ],
]);
