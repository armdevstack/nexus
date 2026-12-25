<?php

declare(strict_types=1);

use Nexus\Diagnostics\Diagnostics;
use Nexus\Graph\SourceLocation;
use Nexus\Impact\Affected;
use Nexus\Impact\ChangeSet;
use Nexus\Impact\CodeChange;
use Nexus\Php\ReachedMethod;

/**
 * @return array<string, string> a blog whose list includes a row that calls methods of a post,
 *                               one from a trait, and of the enum of its status, whose page
 *                               calls a static helper, and whose views call methods a
 *                               collection has and methods on Laravel's own objects
 */
function viewCallsBlog(): array
{
    $routes = json_encode(array_map(
        static fn(string $action): array => ['domain' => null, 'method' => 'GET|HEAD', 'uri' => strtolower(str_replace(['App\Http\Controllers\\', 'Controller@'], ['', '/'], $action)), 'name' => null, 'action' => $action, 'middleware' => ['web']],
        ['App\Http\Controllers\PostController@index', 'App\Http\Controllers\PostController@show'],
    ), JSON_THROW_ON_ERROR);

    return [
        'artisan' => "<?php\n\necho " . var_export($routes, true) . ";\n",
        'app/Http/Controllers/PostController.php' => "<?php\n\nnamespace App\\Http\\Controllers;\n\nclass PostController\n{\n    public function index()\n    {\n        return view('posts.index');\n    }\n\n    public function show()\n    {\n        return view('posts.show');\n    }\n}\n",
        'app/Models/Post.php' => "<?php\n\nnamespace App\\Models;\n\nuse App\\Models\\Concerns\\HasLinks;\n\nclass Post\n{\n    use HasLinks;\n\n    public function title()\n    {\n        return ucfirst(\$this->title);\n    }\n\n    public function count()\n    {\n        return 1;\n    }\n\n    public static function published()\n    {\n        return [];\n    }\n}\n",
        'app/Models/Concerns/HasLinks.php' => "<?php\n\nnamespace App\\Models\\Concerns;\n\ntrait HasLinks\n{\n    public function url()\n    {\n        return \$this->slug();\n    }\n\n    protected function slug()\n    {\n        return 'post';\n    }\n}\n",
        'app/Enums/Status.php' => "<?php\n\nnamespace App\\Enums;\n\nenum Status: string\n{\n    case Draft = 'draft';\n\n    public function label(): string\n    {\n        return ucfirst(\$this->value);\n    }\n}\n",
        'app/Support/Money.php' => "<?php\n\nnamespace App\\Support;\n\nclass Money\n{\n    public static function format(\$amount)\n    {\n        return number_format(\$amount, 2);\n    }\n}\n",
        'resources/views/posts/index.blade.php' => "<p>{{ \$posts->count() }} posts</p>\n@foreach (\$posts as \$post)\n    @include('posts.row')\n@endforeach\n",
        'resources/views/posts/row.blade.php' => "<a href=\"{{ \$post->url() }}\">{{ \$post->title() }}</a>\n<span>{{ \$post->status->label() }}</span>\n",
        'resources/views/posts/show.blade.php' => "<p>{{ \\App\\Support\\Money::format(\$post->price) }}</p>\n<p>{{ \$errors->first('price') }} {{ \$post->unknown() }}</p>\n",
    ];
}

it('reads the methods of the project each view calls, and the code each may run', function (): void {
    $root = temporaryProject(viewCallsBlog());

    try {
        $context = collectIn($root);
        $calls = services()->viewCallsReader()->read($context->project, $context->classes, callGraph($context->project, $context->classes), new Diagnostics()->scope('views'));

        expect($calls->views)->toBe(['posts.row' => ['url', 'title', 'label'], 'posts.show' => ['app\support\money::format']])
            ->and(array_map(static fn(array $reached): array => array_map(static fn(ReachedMethod $one): string => $one->method->key(), $reached), $calls->reached))->toBe([
                'url' => ['app\models\concerns\haslinks::url', 'app\models\concerns\haslinks::slug'],
                'title' => ['app\models\post::title'],
                'label' => ['app\enums\status::label'],
                'app\support\money::format' => ['app\support\money::format'],
            ]);
    } finally {
        removeDirectory($root);
    }
});

it('follows changed code the PHP of a view calls to the actions that render the view, never sure of them', function (CodeChange $change, array $expected): void {
    $root = temporaryProject(viewCallsBlog());

    try {
        $context = collectIn($root, routeCollector(), actionCollector());
        $affected = services()->propagator()->propagate(new ChangeSet(code: [$change]), $context->graph, $context->classes, projectFacts($context->graph, $context->classes, $context->project));
        $actions = array_filter($affected, static fn(Affected $affected): bool => str_starts_with($affected->node->id->value, 'action:'));

        expect(array_values(array_map(static fn(Affected $affected): string => "{$affected->node->label} ({$affected->confidence->value}) from " . implode(' > ', array_slice($affected->path, 0, -1)), $actions)))->toBe($expected);
    } finally {
        removeDirectory($root);
    }
})->with([
    'a method of a trait a view calls on an object' => [CodeChange::inMethod('App\Models\Concerns\HasLinks', 'url', new SourceLocation('app/Models/Concerns/HasLinks.php', 9)), [
        'App\Http\Controllers\PostController@index (inferred) from code:App\Models\Concerns\HasLinks::url > view:posts.row > view:posts.index',
    ]],
    'a method that one calls' => [CodeChange::inMethod('App\Models\Concerns\HasLinks', 'slug', new SourceLocation('app/Models/Concerns/HasLinks.php', 14)), [
        'App\Http\Controllers\PostController@index (inferred) from code:App\Models\Concerns\HasLinks::slug > view:posts.row > view:posts.index',
    ]],
    'a method of an enum' => [CodeChange::inMethod('App\Enums\Status', 'label', new SourceLocation('app/Enums/Status.php', 11)), [
        'App\Http\Controllers\PostController@index (inferred) from code:App\Enums\Status::label > view:posts.row > view:posts.index',
    ]],
    'the body of the class a view calls a method of' => [CodeChange::inBody('App\Models\Post', new SourceLocation('app/Models/Post.php', 9)), [
        'App\Http\Controllers\PostController@index (inferred) from code:App\Models\Post > view:posts.row > view:posts.index',
    ]],
    'a static method a view calls on the class it names' => [CodeChange::inMethod('App\Support\Money', 'format', new SourceLocation('app/Support/Money.php', 9)), [
        'App\Http\Controllers\PostController@show (inferred) from code:App\Support\Money::format > view:posts.show',
    ]],
    'a method of the name of one of a collection' => [CodeChange::inMethod('App\Models\Post', 'count', new SourceLocation('app/Models/Post.php', 18)), []],
    'a static method no view calls' => [CodeChange::inMethod('App\Models\Post', 'published', new SourceLocation('app/Models/Post.php', 23)), []],
]);
