<?php

declare(strict_types=1);

use Nexus\Diagnostics\Doubt;
use Nexus\Php\ClassIndex;
use Nexus\Project\Project;

/**
 * Why a model App\Models\Post the query of loads may have the columns of other tables, as
 * QueryColumns tells it, with the place it names.
 *
 * @param array<string, string> $sources as {@see modelFiles()} takes them
 */
function queryColumnsDoubt(array $sources): ?string
{
    $doubt = withModelClasses($sources, static fn(Project $project, ClassIndex $classes): ?Doubt => services()->queryColumns()->doubt($classes, callGraph($project, $classes), 'App\Models\Post'));

    return $doubt === null ? null : "{$doubt->reason} ({$doubt->location})";
}

it('finds nothing where the query of a model selects the columns of its table alone', function (array $sources): void {
    expect(queryColumnsDoubt($sources))->toBeNull();
})->with([
    'a model' => [['Post' => 'class Post extends Model {}']],
    'a local scope' => [['Post' => "class Post extends Model\n{\n    public function scopePublished(\$query)\n    {\n        return \$query->join('users', 'users.id', '=', 'posts.user_id');\n    }\n}"]],
    'a boot method that adds no scope' => [['Post' => "class Post extends Model\n{\n    protected static function booted(): void\n    {\n        static::creating(fn (\$post) => \$post);\n    }\n}"]],
    'a scope a method of the model adds that no boot method calls' => [['Post' => "class Post extends Model\n{\n    public static function scoped(): void\n    {\n        static::addGlobalScope('joined', fn (\$query) => \$query);\n    }\n}"]],
]);

it('tells the builder of its own a model gives its query', function (array $sources, string $doubt): void {
    expect(queryColumnsDoubt($sources))->toBe($doubt);
})->with([
    '$builder' => [
        ['Post' => "class Post extends Model\n{\n    protected static string \$builder = PostBuilder::class;\n}"],
        'App\Models\Post gives its query a builder of its own, which may join other tables and give a model their columns; Nexus does not follow it. (app/Models/Post.php:12)',
    ],
    '#[UseEloquentBuilder]' => [
        ['Post' => "#[\\Illuminate\\Database\\Eloquent\\Attributes\\UseEloquentBuilder(PostBuilder::class)]\nclass Post extends Model {}"],
        'App\Models\Post gives its query a builder of its own, which may join other tables and give a model their columns; Nexus does not follow it. (app/Models/Post.php:10)',
    ],
    'the $builder of a parent' => [
        ['Post' => 'class Post extends Entity {}', 'Entity' => "abstract class Entity extends Model\n{\n    protected static string \$builder = EntityBuilder::class;\n}"],
        'App\Models\Entity gives its query a builder of its own, which may join other tables and give a model their columns; Nexus does not follow it. (app/Models/Entity.php:12)',
    ],
]);

it('tells the global scopes a model adds to its query', function (array $sources, string $doubt): void {
    expect(queryColumnsDoubt($sources))->toBe($doubt);
})->with([
    '#[ScopedBy]' => [
        ['Post' => "#[\\Illuminate\\Database\\Eloquent\\Attributes\\ScopedBy(Joined::class)]\nclass Post extends Model {}"],
        'App\Models\Post adds global scopes to its query with #[ScopedBy], which may join other tables and give a model their columns; Nexus does not follow them. (app/Models/Post.php:10)',
    ],
    '#[ScopedBy] of a trait' => [
        ['Post' => "class Post extends Model\n{\n    use Scoped;\n}", 'Scoped' => "#[\\Illuminate\\Database\\Eloquent\\Attributes\\ScopedBy(Joined::class)]\ntrait Scoped {}"],
        'App\Models\Scoped adds global scopes to its query with #[ScopedBy], which may join other tables and give a model their columns; Nexus does not follow them. (app/Models/Scoped.php:10)',
    ],
    'addGlobalScope() in booted()' => [
        ['Post' => "class Post extends Model\n{\n    protected static function booted(): void\n    {\n        static::addGlobalScope('joined', fn (\$query) => \$query);\n    }\n}"],
        'App\Models\Post::booted() adds a global scope to the query of App\Models\Post, which may join other tables and give a model their columns; Nexus does not follow it. (app/Models/Post.php:12)',
    ],
    'addGlobalScopes() in a method boot() calls' => [
        ['Post' => "class Post extends Model\n{\n    protected static function boot(): void\n    {\n        parent::boot();\n        static::scope();\n    }\n\n    private static function scope(): void\n    {\n        static::addGlobalScopes([new Joined()]);\n    }\n}"],
        'App\Models\Post::scope() adds a global scope to the query of App\Models\Post, which may join other tables and give a model their columns; Nexus does not follow it. (app/Models/Post.php:18)',
    ],
    'addGlobalScope() in the boot method of a trait' => [
        ['Post' => "class Post extends Model\n{\n    use Scoped;\n}", 'Scoped' => "trait Scoped\n{\n    public static function bootScoped(): void\n    {\n        static::addGlobalScope(new Joined());\n    }\n}"],
        'App\Models\Scoped::bootScoped() adds a global scope to the query of App\Models\Post, which may join other tables and give a model their columns; Nexus does not follow it. (app/Models/Scoped.php:12)',
    ],
]);

it('tells first what the class of the model itself makes so', function (): void {
    expect(queryColumnsDoubt([
        'Post' => "#[\\Illuminate\\Database\\Eloquent\\Attributes\\ScopedBy(Joined::class)]\nclass Post extends Entity {}",
        'Entity' => "abstract class Entity extends Model\n{\n    protected static string \$builder = EntityBuilder::class;\n}",
    ]))->toBe('App\Models\Post adds global scopes to its query with #[ScopedBy], which may join other tables and give a model their columns; Nexus does not follow them. (app/Models/Post.php:10)');
});
