<?php

declare(strict_types=1);

it('reads the relation a method of a model defines, in the model, a trait it uses or a parent', function (string $model, string $method, ?array $expected): void {
    $classes = appClasses([
        'Models/Model.php' => "abstract class Model extends \\Illuminate\\Database\\Eloquent\\Model\n{\n    public function team()\n    {\n        return \$this->belongsTo(Team::class);\n    }\n}",
        'Models/Post.php' => <<<'PHP'
            class Post extends Model
            {
                use Concerns\HasComments;

                public function author()
                {
                    return $this->belongsTo(User::class, 'author_id')->withDefault();
                }

                public function tags()
                {
                    return $this->belongsToMany(Tag::class);
                }

                public function parent()
                {
                    return $this->belongsTo(self::class);
                }

                public function subject()
                {
                    return $this->morphTo();
                }

                public function roles()
                {
                    return $this->morphToMany(\Spatie\Permission\Models\Role::class, 'model');
                }

                public function summary()
                {
                    return $this->title();
                }
            }
            PHP,
        'Models/Concerns/HasComments.php' => "trait HasComments\n{\n    public function comments()\n    {\n        return \$this->hasMany(\\App\\Models\\Comment::class);\n    }\n}",
        'Models/Comment.php' => 'class Comment extends \Illuminate\Database\Eloquent\Model {}',
        'Models/Tag.php' => 'class Tag extends \Illuminate\Database\Eloquent\Model {}',
        'Models/Team.php' => 'class Team extends \Illuminate\Database\Eloquent\Model {}',
        'Models/User.php' => 'class User extends \Illuminate\Database\Eloquent\Model {}',
        'Services/Feed.php' => "class Feed\n{\n    public function posts()\n    {\n        return \$this->hasMany(\\App\\Models\\Post::class);\n    }\n}",
    ]);
    $relation = services()->modelRelations()->of($classes, $model, $method);

    expect($relation === null ? null : [$relation->related, $relation->one])->toBe($expected);
})->with([
    'to one model, with calls on its result' => ['App\Models\Post', 'author', ['App\Models\User', true]],
    'to many models' => ['App\Models\Post', 'tags', ['App\Models\Tag', false]],
    'named in another case' => ['App\Models\Post', 'TAGS', ['App\Models\Tag', false]],
    'in a trait the model uses' => ['App\Models\Post', 'comments', ['App\Models\Comment', false]],
    'in a parent of the model' => ['App\Models\Post', 'team', ['App\Models\Team', true]],
    'to the model itself' => ['App\Models\Post', 'parent', ['App\Models\Post', true]],
    'to a model of a package' => ['App\Models\Post', 'roles', ['Spatie\Permission\Models\Role', false]],
    'to a model of any class' => ['App\Models\Post', 'subject', null],
    'a method that defines no relation' => ['App\Models\Post', 'summary', null],
    'a method the model does not have' => ['App\Models\Post', 'drafts', null],
    'a class that is no model' => ['App\Services\Feed', 'posts', null],
]);

it('gives the model a relation to one model loads for the property named after it, and nothing for other properties', function (string $property, array $expected): void {
    $classes = appClasses([
        'Models/Comment.php' => <<<'PHP'
            class Comment extends \Illuminate\Database\Eloquent\Model
            {
                public function post()
                {
                    return $this->belongsTo(Post::class);
                }

                public function replies()
                {
                    return $this->hasMany(self::class, 'parent_id');
                }

                public function commentable()
                {
                    return $this->morphTo();
                }
            }
            PHP,
        'Models/Post.php' => 'class Post extends \Illuminate\Database\Eloquent\Model {}',
    ]);

    expect(services()->modelRelations()->propertyTypes($classes, 'App\Models\Comment', $property))->toBe($expected);
})->with([
    'a relation to one model' => ['post', ['App\Models\Post']],
    'a relation to many models, which loads a collection' => ['replies', []],
    'a relation to a model of any class' => ['commentable', []],
    'an attribute' => ['body', []],
]);
