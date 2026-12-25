<?php

declare(strict_types=1);

use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Nexus\Laravel\RowWrites;
use Nexus\Php\CalledOn;

/**
 * posts, soft deleted, with a counter, and comments of a post.
 */
const ROW_WRITES_SCHEMA = <<<'PHP'
            Schema::create('posts', function (Blueprint $table) {
                $table->id();
                $table->string('title')->nullable();
                $table->integer('views')->default(0);
                $table->timestamps();
                $table->softDeletes();
            });
            Schema::create('comments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('post_id')->nullable();
                $table->string('body')->nullable();
                $table->timestamps();
            });
    PHP;

const ROW_WRITES_MODELS = [
    'Post' => "class Post extends Model\n{\n    use \\Illuminate\\Database\\Eloquent\\SoftDeletes;\n\n    protected \$guarded = [];\n\n    public function comments()\n    {\n        return \$this->hasMany(Comment::class);\n    }\n}",
    'Comment' => "class Comment extends Model\n{\n    protected \$guarded = [];\n}",
];

/**
 * Makes the call with the post of id 1 on a real database and tells whether it wrote: whether
 * the database ran an insert, an update or a delete for it.
 *
 * @param Closure(Model, Connection): mixed $call
 *
 * @return bool|null null when the installed Eloquent has no such method
 */
function writesForReal(Closure $call): ?bool
{
    $model = conformanceModel(ROW_WRITES_MODELS, 'RowWrites');

    return withRealDatabase(ROW_WRITES_SCHEMA, static function (Connection $connection) use ($model, $call): ?bool {
        $connection->table('posts')->insert(['id' => 1, 'title' => 'Old', 'views' => 5]);
        $connection->table('comments')->insert(['id' => 1, 'post_id' => 1, 'body' => 'Old']);
        $post = $model->newQuery()->findOrFail(1);
        $connection->enableQueryLog();

        try {
            $call($post, $connection);
        } catch (BadMethodCallException|Error $missing) {
            return str_contains($missing->getMessage(), 'undefined method') ? null : throw $missing;
        }

        return array_filter($connection->getQueryLog(), static fn(array $query): bool => preg_match('/^\s*(insert|update|delete|truncate)\b/i', $query['query']) === 1) !== [];
    });
}

it('tells a call writes rows exactly where Eloquent writes them on a real database', function (string $on, string $method, Closure $call): void {
    $wrote = writesForReal($call);

    if ($wrote === null) {
        $this->markTestSkipped("The installed Eloquent has no {$method}().");
    }

    expect(new RowWrites()->writes($method, CalledOn::from($on)))->toBe($wrote);
})->with('row writes');

it('says of no call that it writes without a case that runs it on the real database', function (): void {
    $known = array_unique(array_merge(...array_values(new ReflectionClass(RowWrites::class)->getConstants())));
    $run = array_map(static fn(array $case): string => strtolower($case[1]), array_values(rowWriteCases()));

    expect(array_values(array_diff($known, $run)))->toBe([]);
});
