<?php

declare(strict_types=1);

use Nexus\Laravel\RelationKey;

it('reads the keys Eloquent joins the relation by', function (array $sources, string $method, array $read): void {
    expect(readRelationKeys($sources, $method))->toBe($read);
})->with('relation keys');

it('tells the model whose table holds each key, how Eloquent uses it, and where the relation is', function (): void {
    $classes = appClasses([
        'Models/Post.php' => <<<'PHP'
            class Post extends \Illuminate\Database\Eloquent\Model
            {
                public function author()
                {
                    return $this->belongsTo(User::class);
                }

                public function comments()
                {
                    return $this->hasMany(Comment::class);
                }
            }
            PHP,
        'Models/Comment.php' => 'class Comment extends \Illuminate\Database\Eloquent\Model {}',
        'Models/User.php' => 'class User extends \Illuminate\Database\Eloquent\Model {}',
    ]);
    $describe = static fn(RelationKey $key): string => "{$key->relation}() {$key->kind->value} {$key->column} of {$key->model}, {$key->access->value}, at {$key->location}";

    expect(array_map($describe, services()->relationKeys()->of($classes, 'App\Models\Post')))->toBe([
        'author() foreign key author_id of App\Models\Post, reads, at app/Models/Post.php:7',
        'author() owner key id of App\Models\User, queries, at app/Models/Post.php:7',
        'comments() foreign key post_id of App\Models\Comment, queries, at app/Models/Post.php:12',
        'comments() local key id of App\Models\Post, reads, at app/Models/Post.php:12',
    ]);
});

it('says why it cannot tell a key, at the line that decides it', function (): void {
    $classes = appClasses([
        'Models/Post.php' => <<<'PHP'
            class Post extends Model
            {
                public function author()
                {
                    return $this->belongsTo(User::class, config('blog.author_key'));
                }

                public function role()
                {
                    return $this->belongsTo(\Spatie\Permission\Models\Role::class);
                }

                public function comments()
                {
                    return $this->hasMany(Comment::class, 'comments.article_id');
                }

                public function replies()
                {
                    return $this->hasMany(Comment::class);
                }

                public function tag()
                {
                    return $this->belongsTo(Tag::class, 'tag_id');
                }
            }
            PHP,
        'Models/Model.php' => "abstract class Model extends \\Illuminate\\Database\\Eloquent\\Model\n{\n    public function getForeignKey()\n    {\n        return 'article_id';\n    }\n}",
        'Models/Page.php' => "class Page extends \\Illuminate\\Database\\Eloquent\\Model\n{\n    public function comments()\n    {\n        return \$this->hasMany(Comment::class);\n    }\n}",
        'Models/Comment.php' => 'class Comment extends \Illuminate\Database\Eloquent\Model {}',
        'Models/Tag.php' => "#[\\Illuminate\\Database\\Eloquent\\Attributes\\Table(key: false)]\nclass Tag extends \\Illuminate\\Database\\Eloquent\\Model {}",
        'Models/User.php' => 'class User extends \Illuminate\Database\Eloquent\Model {}',
    ]);
    $describe = static fn(RelationKey $key): string => "{$key->relation}() {$key->kind->value}: {$key->doubt?->reason} ({$key->doubt?->location})";
    $doubted = static fn(string $model): array => array_values(array_map($describe, array_filter(
        services()->relationKeys()->of($classes, $model),
        static fn(RelationKey $key): bool => $key->doubt !== null,
    )));

    expect($doubted('App\Models\Post'))->toBe([
        'author() foreign key: Nexus cannot tell the foreign key App\Models\Post::author() passes: the source does not spell it out as a string. (app/Models/Post.php:7)',
        'role() foreign key: Nexus does not read Spatie\Permission\Models\Role, a class outside the project, so it cannot tell its key name. (app/Models/Post.php:12)',
        'role() owner key: Nexus does not read Spatie\Permission\Models\Role, a class outside the project, so it cannot tell its key name. (app/Models/Post.php:12)',
        'comments() foreign key: App\Models\Post::comments() names its foreign key comments.article_id with a table, which Nexus does not follow. (app/Models/Post.php:17)',
        'replies() foreign key: App\Models\Model::getForeignKey() may change the keys App\Models\Post::replies() joins by, which Nexus does not follow. (app/Models/Model.php:7)',
        // Eloquent cannot build a relation to a model without a key without a deprecation, so the conformance test leaves it out.
        'tag() owner key: App\Models\Tag has no key: its #[Table] gives it none. (app/Models/Tag.php:5)',
    ])->and($doubted('App\Models\Page'))->toBe([]);
});

it('leaves out the relations whose keys it does not read and the methods that define none', function (): void {
    $classes = appClasses([
        'Models/Post.php' => <<<'PHP'
            class Post extends \Illuminate\Database\Eloquent\Model
            {
                public function tags()
                {
                    return $this->belongsToMany(Tag::class);
                }

                public function subject()
                {
                    return $this->morphTo();
                }

                public function images()
                {
                    return $this->morphMany(Image::class, 'imageable');
                }

                public function editor()
                {
                    return $this->belongsTo($this->editorClass());
                }

                public function summary()
                {
                    return $this->title();
                }
            }
            PHP,
    ]);

    expect(services()->relationKeys()->of($classes, 'App\Models\Post'))->toBe([]);
});
