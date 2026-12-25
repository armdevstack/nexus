<?php

declare(strict_types=1);

use Nexus\Diagnostics\Diagnostics;
use Nexus\Php\ClassIndex;
use Nexus\Php\FunctionScope;
use Nexus\Php\PhpFileParser;
use Nexus\Php\ScopedNodeFinder;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name;

/**
 * The model whose instances the argument of `subject()` holds, in a method of a controller
 * next to the models Post, Comment and Tag, of which Post declares a static method `archive()`.
 */
function queryModelOf(string $body): ?string
{
    return readSubject($body, static fn(ClassIndex $classes, Expr $argument, FunctionScope $scope): ?string => services()->queryResults()->modelOf($classes, $argument, $scope));
}

/**
 * The model of the one instance the argument of `subject()` holds, in the controller
 * {@see queryModelOf()} describes.
 */
function fetchedModelOf(string $body): ?string
{
    return readSubject($body, static fn(ClassIndex $classes, Expr $argument, FunctionScope $scope): ?string => services()->queryResults()->fetched($classes, $argument, $scope));
}

/**
 * What the reader tells of the argument of `subject()`, in the controller
 * {@see queryModelOf()} describes.
 *
 * @param Closure(ClassIndex, Expr, FunctionScope): ?string $read
 */
function readSubject(string $body, Closure $read): ?string
{
    $root = temporaryProject([
        ...modelFiles([
            'Post' => "class Post extends Model\n{\n    public static function archive(): array\n    {\n        return [];\n    }\n\n    public function comments()\n    {\n        return \$this->hasMany(Comment::class)->latest();\n    }\n\n    public function tags()\n    {\n        return \$this->belongsToMany('App\\Models\\Tag');\n    }\n\n    public function subject()\n    {\n        return \$this->morphTo();\n    }\n}",
            'Comment' => "class Comment extends Model\n{\n    public function post(): BelongsTo\n    {\n        return \$this->belongsTo(Post::class);\n    }\n}",
            'Tag' => 'class Tag extends Model {}',
        ]),
        'app/Http/Controllers/PostController.php' => "<?php\n\nnamespace App\\Http\\Controllers;\n\nuse App\\Models\\Comment;\nuse App\\Models\\Post;\nuse App\\Models\\Tag;\n\n"
            . "class PostController\n{\n    public function show(Post \$post, Comment|Tag \$either, \$untyped, int \$id)\n    {\n{$body}\n    }\n}\n",
    ]);

    try {
        $project = services()->projectLoader()->load($root);
        $classes = services()->classIndexer()->index($project, new Diagnostics()->scope('classes'));
        $found = ScopedNodeFinder::find(
            new PhpFileParser()->parse($project->path('app/Http/Controllers/PostController.php')),
            static fn(Node $node): bool => $node instanceof FuncCall && $node->name instanceof Name && $node->name->toString() === 'subject',
        )[0] ?? throw new LogicException('The code does not call subject().');
        $argument = $found->node instanceof FuncCall ? $found->node->getArgs()[0]->value : throw new LogicException('subject() takes an argument.');

        return $read($classes, $argument, $found->scope);
    } finally {
        removeDirectory($root);
    }
}

it('tells which model a query gives', function (string $body, ?string $model): void {
    expect(queryModelOf($body))->toBe($model);
})->with([
    'a model found by its key' => ['subject(Post::findOrFail($id));', 'App\Models\Post'],
    'a page of a query' => ["subject(Post::whereNull('deleted_at')->when(\$id, fn (\$query) => \$query->latest())->orderBy('id')->cursorPaginate(10));", 'App\Models\Post'],
    'a page with its query string' => ['subject(Post::query()->paginate()->withQueryString());', 'App\Models\Post'],
    'the models a query gets, loaded' => ["subject(Comment::with('post')->get()->load('author'));", 'App\Models\Comment'],
    'a parameter declared with a model' => ['subject($post);', 'App\Models\Post'],
    'a parameter declared with a model, loaded' => ["subject(\$post->loadMissing('comments'));", 'App\Models\Post'],
    'a variable a query gives' => ["\$posts = Post::latest()->get();\nsubject(\$posts);", 'App\Models\Post'],
    'a query built in steps' => ["\$query = Post::query();\n\$query = \$query->where('id', \$id);\nsubject(\$query->first());", 'App\Models\Post'],
    'a query in a variable, run' => ["\$query = Post::query()->orderBy('id');\nsubject(\$query->paginate(20)->withQueryString());", 'App\Models\Post'],
    'a variable a closure takes' => ["\$post = Post::first();\n\$respond = function () use (\$post) {\n    return subject(\$post);\n};", 'App\Models\Post'],
    'a variable an arrow function sees' => ["\$posts = Post::all();\n\$respond = fn () => subject(\$posts);", 'App\Models\Post'],
    'a parameter given itself' => ["\$post = \$post->fresh();\nsubject(\$post);", 'App\Models\Post'],
    'variables that name each other, and a query' => ["\$a = \$b;\n\$b = \$a;\n\$b = Post::first();\nsubject(\$a);", null],
    'a variable another one names' => ["\$posts = Post::all();\n\$shown = \$posts;\n\$listed = \$posts;\nsubject(\$listed);", 'App\Models\Post'],
    'values that agree' => ["if (\$id) {\n    \$post = Post::find(\$id);\n} else {\n    \$post = Post::first();\n}\nsubject(\$post);", 'App\Models\Post'],
    'the models a relation of a model gets' => ["subject(\$post->comments()->where('approved', true)->get());", 'App\Models\Comment'],
    'a relation to many models, read as a property' => ['subject($post->comments);', 'App\Models\Comment'],
    'a relation that names its model as a string' => ['subject($post->tags);', 'App\Models\Tag'],
    'a relation to one model of a model a query finds' => ['subject(Comment::findOrFail($id)->post);', 'App\Models\Post'],
]);

it('reads no model where the source does not show one', function (string $body): void {
    expect(queryModelOf($body))->toBeNull();
})->with([
    'a query that has not run' => ["subject(Post::where('id', \$id));"],
    'a query of the database' => ['subject(Post::query()->toBase()->get());'],
    'plucked values' => ["subject(Post::pluck('title'));"],
    'a count' => ['subject(Post::count());'],
    'models mapped to something else' => ['subject(Post::all()->map(fn ($post) => $post->title));'],
    'a relation the model does not define' => ['subject($post->drafts()->get());'],
    'a relation that has not run' => ['subject($post->comments());'],
    'a relation to a model of any class' => ['subject($post->subject);'],
    'a relation of the models a query gets' => ['subject(Post::all()->comments);'],
    'a property that is no relation' => ['subject($post->title);'],
    'a static method of the model' => ['subject(Post::archive());'],
    'a static method of the model, run' => ['subject(Post::archive()->get());'],
    'a parameter of several types' => ['subject($either);'],
    'an untyped parameter' => ['subject($untyped);'],
    'a class that is not a model' => ["subject(\\Illuminate\\Support\\Facades\\DB::table('posts')->get());"],
    'an array' => ["subject(['title' => 'A title']);"],
    'values of two models' => ["\$item = \$id ? Post::find(\$id) : null;\n\$item = Comment::first();\nsubject(\$item);"],
    'values of a query and its results' => ["\$posts = Post::query();\n\$posts = \$posts->get();\nsubject(\$posts);"],
    'a value from a foreach' => ["foreach (Post::all() as \$post) {\n    subject(\$post);\n}"],
    'a variable a closure does not take' => ["\$post = Post::first();\n\$respond = function () {\n    return subject(\$post);\n};"],
    'a property' => ['subject($this->post);'],
    'variables that name each other, many times over' => [str_repeat("\$a = \$b;\n", 8) . str_repeat("\$b = \$a;\n", 8) . 'subject($a);'],
    'a variable given only itself' => ["\$item = \$item->fresh();\nsubject(\$item);"],
]);

it('tells the model of the one instance a query finds', function (string $body, ?string $model): void {
    expect(fetchedModelOf($body))->toBe($model);
})->with([
    'a model found by its key' => ['subject(Post::findOrFail($id));', 'App\Models\Post'],
    'the first model of a query' => ["subject(Comment::where('id', \$id)->latest()->first());", 'App\Models\Comment'],
    'a model created' => ["subject(Tag::create(['name' => 'news']));", 'App\Models\Tag'],
    'a model found, loaded' => ["subject(Post::find(\$id)->load('comments'));", 'App\Models\Post'],
    'the first of the models a query gets' => ['subject(Post::all()->first());', 'App\Models\Post'],
    'a parameter declared with a model' => ['subject($post);', 'App\Models\Post'],
    'a variable every value of which is one model' => ["if (\$id) {\n    \$post = Post::find(\$id);\n} else {\n    \$post = Post::firstOrFail();\n}\nsubject(\$post);", 'App\Models\Post'],
    'models a query gets' => ['subject(Post::all());', null],
    'a page of models' => ['subject(Post::latest()->paginate());', null],
    'models a query gets, sorted' => ["subject(Post::get()->sortBy('id'));", null],
    'a query that has not run' => ["subject(Post::where('id', \$id));", null],
    'a static method of the model' => ['subject(Post::archive());', null],
    'a variable that holds one model or more' => ["if (\$id) {\n    \$post = Post::find(\$id);\n} else {\n    \$post = Post::all();\n}\nsubject(\$post);", null],
    'the first model of a relation' => ["subject(\$post->comments()->where('approved', true)->first());", 'App\Models\Comment'],
    'a relation to one model, read as a property' => ['subject(Comment::find($id)->post);', 'App\Models\Post'],
    'a relation of the model a relation gives' => ['subject(Comment::find($id)->post->comments()->firstOrFail());', 'App\Models\Comment'],
    'a relation to many models, read as a property, picked from' => ['subject($post->comments->first());', 'App\Models\Comment'],
    'a relation to many models, read as a property' => ['subject($post->comments);', null],
]);
