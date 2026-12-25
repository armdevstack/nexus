<?php

declare(strict_types=1);

use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;

/**
 * users with a uuid, posts with user_id, editor_uuid and writer_id, which a later migration
 * renames to author_ref, and comments with post_id.
 */
const RELATION_KEY_CONFORMANCE_SCHEMA = <<<'PHP'
            Schema::create('users', function (Blueprint $table) {
                $table->id();
                $table->string('uuid')->nullable();
            });
            Schema::create('posts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable();
                $table->string('editor_uuid')->nullable();
                $table->foreignId('writer_id')->nullable();
            });
            Schema::create('comments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('post_id')->nullable();
            });
            Schema::table('posts', function (Blueprint $table) {
                $table->renameColumn('writer_id', 'author_ref');
            });
    PHP;

/**
 * What the relation of a Post of the case gives on the real database, where every key the
 * tables have points at a row: `found` when it finds that row, `nothing` when it finds none,
 * `fails` when its query fails.
 *
 * @param array<string, string> $sources as modelFiles() takes them
 */
function relationForReal(array $sources, string $method): string
{
    $post = conformanceModel($sources, 'MissingRelationKeyColumn');

    try {
        $related = withRealDatabase(RELATION_KEY_CONFORMANCE_SCHEMA, static function (Connection $connection) use ($post, $method): mixed {
            $connection->table('users')->insert(['id' => 1, 'uuid' => 'u-1']);
            $connection->table('posts')->insert(['id' => 1, 'user_id' => 1, 'editor_uuid' => 'u-1', 'author_ref' => 1]);
            $connection->table('comments')->insert(['id' => 1, 'post_id' => 1]);

            return $post->newQuery()->findOrFail(1)->getRelationValue($method);
        });
    } catch (QueryException) {
        return 'fails';
    }

    return $related === null || ($related instanceof Collection && $related->isEmpty()) ? 'nothing' : 'found';
}

it('reports a relation key exactly where the relation breaks on the real database', function (array $sources, string $method, string $outcome): void {
    $findings = array_values(array_filter(
        checkProject(RELATION_KEY_CONFORMANCE_SCHEMA, $sources, 'missing-relation-key-column'),
        static fn(string $reported): bool => str_starts_with($reported, 'app/'),
    ));
    $reported = match (true) {
        $findings === [] => 'found',
        count($findings) === 1 && str_contains($findings[0], 'Eloquent reads the key as null, so the relation finds nothing.') => 'nothing',
        count($findings) === 1 && str_contains($findings[0], 'the query of the relation fails on the missing column.') => 'fails',
        default => implode("\n", $findings),
    };

    expect($reported)->toBe($outcome)
        ->and(relationForReal($sources, $method))->toBe($outcome);
})->with([
    'belongsTo(), its keys in both tables' => [
        ['Post' => "class Post extends Model\n{\n    public function user()\n    {\n        return \$this->belongsTo(User::class);\n    }\n}", 'User' => 'class User extends Model {}'],
        'user',
        'found',
    ],
    'belongsTo(), a foreign key the table lacks' => [
        ['Post' => "class Post extends Model\n{\n    public function author()\n    {\n        return \$this->belongsTo(User::class);\n    }\n}", 'User' => 'class User extends Model {}'],
        'author',
        'nothing',
    ],
    'belongsTo(), a foreign key renamed' => [
        ['Post' => "class Post extends Model\n{\n    public function writer()\n    {\n        return \$this->belongsTo(User::class);\n    }\n}", 'User' => 'class User extends Model {}'],
        'writer',
        'nothing',
    ],
    'belongsTo(), keys passed' => [
        ['Post' => "class Post extends Model\n{\n    public function editor()\n    {\n        return \$this->belongsTo(User::class, 'editor_uuid', 'uuid');\n    }\n}", 'User' => 'class User extends Model {}'],
        'editor',
        'found',
    ],
    'belongsTo(), an owner key the related table lacks' => [
        ['Post' => "class Post extends Model\n{\n    public function user()\n    {\n        return \$this->belongsTo(User::class, 'user_id', 'code');\n    }\n}", 'User' => 'class User extends Model {}'],
        'user',
        'fails',
    ],
    'hasMany(), its keys in both tables' => [
        ['Post' => "class Post extends Model\n{\n    public function comments()\n    {\n        return \$this->hasMany(Comment::class);\n    }\n}", 'Comment' => 'class Comment extends Model {}'],
        'comments',
        'found',
    ],
    'hasMany(), a foreign key the related table lacks' => [
        ['Post' => "class Post extends Model\n{\n    public function comments()\n    {\n        return \$this->hasMany(Comment::class, 'article_id');\n    }\n}", 'Comment' => 'class Comment extends Model {}'],
        'comments',
        'fails',
    ],
    'hasOne(), a local key the table lacks' => [
        ['Post' => "class Post extends Model\n{\n    public function comment()\n    {\n        return \$this->hasOne(Comment::class, 'post_id', 'code');\n    }\n}", 'Comment' => 'class Comment extends Model {}'],
        'comment',
        'nothing',
    ],
]);
