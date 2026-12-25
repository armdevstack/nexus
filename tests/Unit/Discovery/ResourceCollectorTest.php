<?php

declare(strict_types=1);

use Nexus\Analysis\AnalysisContext;
use Nexus\Diagnostics\Diagnostic;
use Nexus\Diagnostics\Diagnostics;
use Nexus\Graph\Edge;
use Nexus\Graph\EdgeKind;
use Nexus\Graph\Graph;
use Nexus\Graph\Node;
use Nexus\Graph\NodeKind;

/**
 * Collects the models and the resources of a project with the models Post and Comment, the
 * given resources under app/Http/Resources and the given other files.
 *
 * @param array<string, string> $resources class => code after the namespace and imports
 * @param array<string, string> $files path => code after the opening tag
 */
function collectResources(array $resources, array $files = []): AnalysisContext
{
    $code = [];

    foreach ($resources as $class => $body) {
        $code["app/Http/Resources/{$class}.php"] = "<?php\n\nnamespace App\\Http\\Resources;\n\nuse App\\Models\\Comment;\nuse App\\Models\\Post;\n"
            . "use Illuminate\\Http\\Resources\\Json\\JsonResource;\n\n{$body}\n";
    }

    foreach ($files as $path => $body) {
        $code[$path] = "<?php\n\n{$body}\n";
    }

    $root = temporaryProject([
        ...modelFiles(['Post' => 'class Post extends Model {}', 'Comment' => 'class Comment extends Model {}']),
        ...$code,
    ]);

    try {
        $project = services()->projectLoader()->load($root);
        $diagnostics = new Diagnostics();
        $context = analysisContext($project, services()->classIndexer()->index($project, $diagnostics->scope('classes')), $diagnostics);
        services()->modelCollector()->collect($context);
        services()->resourceCollector()->collect($context);

        return $context;
    } finally {
        removeDirectory($root);
    }
}

/**
 * @return list<Diagnostic> the diagnostics of the resource collector, without those of the
 *                          models, whose tables no migration creates here
 */
function resourceDiagnostics(AnalysisContext $context): array
{
    return array_values(array_filter($context->diagnostics->all(), static fn(Diagnostic $diagnostic): bool => $diagnostic->source === 'resources'));
}

/**
 * @return list<string> each resource with the models it wraps, how sure and where from
 */
function describeResources(Graph $graph): array
{
    $lines = [];

    foreach ($graph->nodes(NodeKind::Resource) as $resource) {
        $wraps = array_map(
            static fn(Edge $edge): string => substr((string) $edge->target, strlen('model:')) . " {$edge->confidence->value} at {$edge->evidence}",
            $graph->edgesFrom($resource->id, EdgeKind::Wraps),
        );
        $lines[] = "{$resource->label} ({$resource->attributes['unread_creations']} unread): " . implode(', ', $wraps);
    }

    return $lines;
}

it('links each resource to the models that tie to it', function (array $resources, array $files, array $expected): void {
    expect(describeResources(collectResources($resources, $files)->graph))->toBe($expected);
})->with([
    'the name Laravel gives the resource of a model' => [
        ['PostResource' => 'class PostResource extends JsonResource {}'],
        [],
        ['App\Http\Resources\PostResource (0 unread): App\Models\Post inferred at app/Http/Resources/PostResource.php:9'],
    ],
    'the #[UseResource] attribute of a model' => [
        ['Article' => 'class Article extends JsonResource {}'],
        ['app/Models/Note.php' => "namespace App\\Models;\n\n#[\\Illuminate\\Database\\Eloquent\\Attributes\\UseResource(\\App\\Http\\Resources\\Article::class)]\nclass Note extends \\Illuminate\\Database\\Eloquent\\Model {}"],
        ['App\Http\Resources\Article (0 unread): App\Models\Note certain at app/Models/Note.php:5'],
    ],
    'a @mixin tag, through the imports' => [
        ['Article' => "/**\n * The article page.\n *\n * @mixin Post\n */\nclass Article extends JsonResource {}"],
        [],
        ['App\Http\Resources\Article (0 unread): App\Models\Post certain at app/Http/Resources/Article.php:12'],
    ],
    'a @mixin tag naming a class that is not a model' => [
        ['Article' => "/**\n * @mixin \\App\\Support\\Helper\n */\nclass Article extends JsonResource {}"],
        [],
        ['App\Http\Resources\Article (0 unread): '],
    ],
    'a @mixin tag with a generic type' => [
        ['Article' => "/**\n * @mixin \\Illuminate\\Database\\Eloquent\\Builder<Post>\n */\nclass Article extends JsonResource {}"],
        [],
        ['App\Http\Resources\Article (0 unread): '],
    ],
    'creations in a controller' => [
        ['Article' => 'class Article extends JsonResource {}'],
        ['app/Http/Controllers/ArticleController.php' => "namespace App\\Http\\Controllers;\n\nuse App\\Http\\Resources\\Article;\nuse App\\Models\\Comment;\nuse App\\Models\\Post;\n\n"
            . "class ArticleController\n{\n    public function index()\n    {\n        \$posts = Post::latest()->paginate();\n\n        return Article::collection(\$posts);\n    }\n\n"
            . "    public function show(Comment \$comment)\n    {\n        return new Article(\$comment);\n    }\n\n"
            . "    public function feed()\n    {\n        return Article::make(\$this->feed->latest());\n    }\n}"],
        ['App\Http\Resources\Article (1 unread): App\Models\Comment certain at app/Http/Controllers/ArticleController.php:20, App\Models\Post certain at app/Http/Controllers/ArticleController.php:15'],
    ],
    'a creation in a trait of a controller' => [
        ['Article' => 'class Article extends JsonResource {}'],
        ['app/Http/Controllers/Admin/HandlesPosts.php' => "namespace App\\Http\\Controllers\\Admin;\n\nuse App\\Http\\Resources\\Article;\nuse App\\Models\\Post;\n\n"
            . "trait HandlesPosts\n{\n    public function postsApi()\n    {\n        \$posts = Post::orderByDesc('id')->paginate(10);\n\n        return Article::collection(\$posts);\n    }\n}"],
        ['App\Http\Resources\Article (0 unread): App\Models\Post certain at app/Http/Controllers/Admin/HandlesPosts.php:14'],
    ],
    'a constructor that passes what it is given on' => [
        ['Article' => "class Article extends JsonResource\n{\n    public function __construct(\$resource, private bool \$full = false)\n    {\n        parent::__construct(\$resource);\n    }\n}"],
        ['routes/api.php' => "use App\\Http\\Resources\\Article;\nuse App\\Models\\Post;\n\nRoute::get('/posts/{post}', fn (Post \$post) => new Article(\$post));"],
        ['App\Http\Resources\Article (0 unread): App\Models\Post certain at routes/api.php:6'],
    ],
    'a constructor that wraps something else' => [
        ['Article' => "class Article extends JsonResource\n{\n    public function __construct(\$post)\n    {\n        parent::__construct(\$post->latestRevision);\n    }\n}"],
        ['routes/api.php' => "use App\\Http\\Resources\\Article;\nuse App\\Models\\Post;\n\nRoute::get('/posts/{post}', fn (Post \$post) => new Article(\$post));"],
        ['App\Http\Resources\Article (0 unread): '],
    ],
    'a constructor of a parent that changes what it is given' => [
        [
            'BaseArticle' => "abstract class BaseArticle extends JsonResource\n{\n    public function __construct(\$resource)\n    {\n        \$resource = \$resource->fresh();\n        parent::__construct(\$resource);\n    }\n}",
            'Article' => 'class Article extends BaseArticle {}',
        ],
        ['routes/api.php' => "use App\\Http\\Resources\\Article;\nuse App\\Models\\Post;\n\nRoute::get('/posts/{post}', fn (Post \$post) => new Article(\$post));"],
        ['App\Http\Resources\Article (0 unread): '],
    ],
    'a creation in a routes file' => [
        ['Article' => 'class Article extends JsonResource {}'],
        ['routes/api.php' => "use App\\Http\\Resources\\Article;\nuse App\\Models\\Post;\n\nRoute::get('/posts/{id}', fn (\$id) => new Article(Post::findOrFail(\$id)));"],
        ['App\Http\Resources\Article (0 unread): App\Models\Post certain at routes/api.php:6'],
    ],
    'a creation that settles what the name of a resource infers' => [
        ['PostResource' => 'class PostResource extends JsonResource {}'],
        ['routes/api.php' => "use App\\Http\\Resources\\PostResource;\nuse App\\Models\\Post;\n\nRoute::get('/posts', fn () => PostResource::collection(Post::all()));"],
        ['App\Http\Resources\PostResource (0 unread): App\Models\Post certain at routes/api.php:6'],
    ],
    'the resource toResource() and toResourceCollection() are given' => [
        ['Article' => 'class Article extends JsonResource {}'],
        ['routes/api.php' => "use App\\Http\\Resources\\Article;\nuse App\\Models\\Comment;\nuse App\\Models\\Post;\n\n"
            . "Route::get('/posts/{post}', fn (Post \$post) => \$post->toResource(Article::class));\n"
            . "Route::get('/comments', fn () => Comment::all()->toResourceCollection('App\\Http\\Resources\\Article'));\n"
            . "Route::get('/feed', fn () => feed()->toResource(Article::class));"],
        ['App\Http\Resources\Article (1 unread): App\Models\Comment certain at routes/api.php:8, App\Models\Post certain at routes/api.php:7'],
    ],
    'a toResource() given no resource, which Laravel picks by the model' => [
        ['Article' => 'class Article extends JsonResource {}'],
        ['routes/api.php' => "use App\\Models\\Post;\n\nRoute::get('/posts/{post}', fn (Post \$post) => \$post->toResource());\n// Article"],
        ['App\Http\Resources\Article (0 unread): '],
    ],
    'a static call that creates nothing' => [
        ['Article' => 'class Article extends JsonResource {}'],
        ['routes/api.php' => "use App\\Http\\Resources\\Article;\nuse App\\Models\\Post;\n\nArticle::withoutWrapping(Post::all());"],
        ['App\Http\Resources\Article (0 unread): '],
    ],
]);

it('reports a code file it cannot parse, whose places it does not read', function (): void {
    $context = collectResources(
        ['Article' => 'class Article extends JsonResource {}'],
        ['routes/api.php' => "use App\\Http\\Resources\\Article;\n\nRoute::get('/posts', fn () => new Article(Post::all())"],
    );

    expect(describeDiagnostics(resourceDiagnostics($context)))->toBe([
        'resources app/Http/Resources/Article.php:9: Nexus finds no model App\Http\Resources\Article wraps: '
            . "neither #[UseResource], a @mixin tag nor Laravel's naming rule ties it to one, and the project creates it nowhere Nexus reads.",
        "resources routes/api.php:6: PHP syntax error: Syntax error, unexpected EOF, expecting ')'; the places in the file that may create a resource are not read.",
    ]);
});

it('reads a file that names a resource in another case, and skips one that names none', function (): void {
    $graph = collectResources(
        ['Article' => 'class Article extends JsonResource {}'],
        [
            'routes/api.php' => "use App\\Http\\Resources\\ARTICLE as Shown;\nuse App\\Models\\Post;\n\nRoute::get('/posts', fn () => Shown::collection(Post::all()));",
            'routes/web.php' => "Route::get('/', fn () => 'Articles are elsewhere');",
        ],
    )->graph;

    expect(describeResources($graph))->toBe(['App\Http\Resources\Article (0 unread): App\Models\Post certain at routes/api.php:6']);
});

it('leaves out what is not a resource a model can be given to', function (): void {
    $graph = collectResources([
        'BaseResource' => 'abstract class BaseResource extends JsonResource {}',
        'PostCollection' => 'class PostCollection extends \Illuminate\Http\Resources\Json\ResourceCollection {}',
        'PostResource' => 'class PostResource extends BaseResource {}',
    ])->graph;

    expect(array_map(static fn(Node $resource): string => $resource->label, $graph->nodes(NodeKind::Resource)))->toBe(['App\Http\Resources\PostResource']);
});

it('keeps the methods of its own Laravel runs on each resource as it sends it, toArray() first, as an entry keeps them', function (): void {
    $graph = collectResources([
        'PostResource' => "class PostResource extends JsonResource\n{\n    public function with(\$request): array\n    {\n        return [];\n    }\n\n    public function toArray(\$request): array\n    {\n        return [];\n    }\n\n    private function title(): string\n    {\n        return '';\n    }\n}",
        'CommentResource' => 'class CommentResource extends JsonResource {}',
        'AuthorResource' => "class AuthorResource extends \\Illuminate\\Http\\Resources\\JsonApi\\JsonApiResource\n{\n    public function toAttributes(\$request): array\n    {\n        return [];\n    }\n}",
    ])->graph;

    expect(describeNodes($graph, NodeKind::Resource, ['class', 'method', 'methods', 'in_project']))->toBe([
        'resource:App\Http\Resources\AuthorResource class=App\Http\Resources\AuthorResource method=toAttributes methods=toAttributes in_project=1',
        'resource:App\Http\Resources\CommentResource class=App\Http\Resources\CommentResource method= methods= in_project=1',
        'resource:App\Http\Resources\PostResource class=App\Http\Resources\PostResource method=toArray methods=toArray,with in_project=1',
    ]);
});

it('reports a resource it links to no model, and says why', function (array $files, string $why, string $article = 'class Article extends JsonResource {}'): void {
    $context = collectResources(['Article' => $article], $files);

    expect(describeDiagnostics(resourceDiagnostics($context)))->toBe([
        'resources app/Http/Resources/Article.php:9: Nexus finds no model App\Http\Resources\Article wraps: '
            . "neither #[UseResource], a @mixin tag nor Laravel's naming rule ties it to one, and {$why}",
    ]);
})->with([
    'created nowhere' => [[], 'the project creates it nowhere Nexus reads.'],
    'created once, from an array' => [
        ['routes/api.php' => "use App\\Http\\Resources\\Article;\n\nRoute::get('/', fn () => new Article(['title' => 'A title']));"],
        'the one place that creates it passes neither a query that starts at a model nor a variable or parameter that holds one.',
    ],
    'created with a constructor that wraps something else' => [
        ['routes/api.php' => "use App\\Http\\Resources\\Article;\n\nRoute::get('/', fn () => new Article(App\\Models\\Post::first()));"],
        'its constructor wraps something other than what it is given, or does so in a way Nexus does not follow.',
        "class Article extends JsonResource\n{\n    public function __construct(\$post)\n    {\n        parent::__construct(\$post->latestRevision);\n    }\n}",
    ],
    'created twice, from what Nexus cannot read' => [
        ['routes/api.php' => "use App\\Http\\Resources\\Article;\n\nRoute::get('/', fn () => new Article(\$feed));\nRoute::get('/all', fn () => Article::collection(feed()));"],
        'none of the 2 places that create it passes a query that starts at a model, or a variable or parameter that holds one.',
    ],
]);

it('adds nothing to a project without resources', function (): void {
    $context = collectResources([]);

    expect($context->graph->nodes(NodeKind::Resource))->toBe([])
        ->and(resourceDiagnostics($context))->toBe([]);
});
