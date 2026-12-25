<?php

declare(strict_types=1);

use Nexus\Analysis\CollectorFailed;
use Nexus\Graph\EdgeKind;
use Nexus\Graph\Node;
use Nexus\Graph\NodeId;
use Nexus\Graph\NodeKind;

const ROUTE_LIST = '[{"domain":null,"method":"GET|HEAD","uri":"posts","name":null,"action":"Closure","middleware":["web"]}]';

it('reads routes from artisan and links them to controller actions', function (): void {
    expect(describeEdges(collectInto('blog', routeCollector())->graph, EdgeKind::RoutesTo))->toBe([
        'route:GET / -> action:App\Http\Controllers\HomeController@__invoke (certain)',
        'route:GET /archived-posts -> action:App\Http\Controllers\ArchivedPostController@index (certain)',
        'route:GET /posts -> action:App\Http\Controllers\PostController@index (certain)',
        'route:GET /posts/{post} -> action:App\Http\Controllers\PostController@show (certain)',
        'route:GET /sanctum/csrf-cookie -> action:Laravel\Sanctum\Http\Controllers\CsrfCookieController@show (certain)',
        'route:GET admin.blog.test/posts -> action:App\Http\Controllers\PostController@index (certain)',
        'route:POST /posts -> action:App\Http\Controllers\PostController@store (certain)',
    ]);
});

it('keeps closure routes without an action', function (): void {
    $graph = collectInto('blog', routeCollector())->graph;

    expect($graph->node(NodeId::route('GET', 'up'))?->attributes)->toBe([
        'name' => null,
        'methods' => ['GET'],
        'middleware' => [],
        'action' => 'Closure',
    ])->and($graph->edgesFrom(NodeId::route('GET', 'up')))->toBe([]);
});

it('points project actions at their methods and marks vendor actions', function (): void {
    $graph = collectInto('blog', routeCollector())->graph;
    $home = $graph->node(NodeId::action('App\Http\Controllers\HomeController', '__invoke'));
    $csrf = $graph->node(NodeId::action('Laravel\Sanctum\Http\Controllers\CsrfCookieController', 'show'));

    expect((string) $home?->location)->toBe('app/Http/Controllers/HomeController.php:7')
        ->and($home?->attributes)->toBe(['class' => 'App\Http\Controllers\HomeController', 'method' => '__invoke', 'in_project' => true])
        ->and($csrf?->location)->toBeNull()
        ->and($csrf?->attributes)->toBe([
            'class' => 'Laravel\Sanctum\Http\Controllers\CsrfCookieController',
            'method' => 'show',
            'in_project' => false,
        ]);
});

it('points an inherited action at the method of the parent controller that runs', function (): void {
    $graph = collectInto('blog', routeCollector())->graph;

    expect((string) $graph->node(NodeId::action('App\Http\Controllers\ArchivedPostController', 'index'))?->location)
        ->toBe('app/Http/Controllers/PostController.php:17');
});

it('points an action a trait gives at the trait method that runs, under any name', function (): void {
    $routes = json_encode([
        ['domain' => null, 'method' => 'GET|HEAD', 'uri' => 'posts', 'name' => null, 'action' => 'App\Http\PostController@index', 'middleware' => []],
        ['domain' => null, 'method' => 'GET|HEAD', 'uri' => 'drafts', 'name' => null, 'action' => 'App\Http\PostController@drafts', 'middleware' => []],
    ], JSON_THROW_ON_ERROR);
    $root = temporaryProject([
        'artisan' => "<?php\n\necho " . var_export($routes, true) . ";\n",
        'app/Http/PostController.php' => "<?php\n\nnamespace App\\Http;\n\nclass PostController\n{\n    use ListsPosts {\n        all as drafts;\n    }\n}\n",
        'app/Http/ListsPosts.php' => "<?php\n\nnamespace App\\Http;\n\ntrait ListsPosts\n{\n    public function index() {}\n\n    public function all() {}\n}\n",
    ]);

    try {
        $graph = collectIn($root, routeCollector())->graph;

        expect((string) $graph->node(NodeId::action('App\Http\PostController', 'index'))?->location)->toBe('app/Http/ListsPosts.php:7')
            ->and((string) $graph->node(NodeId::action('App\Http\PostController', 'drafts'))?->location)->toBe('app/Http/ListsPosts.php:9');
    } finally {
        removeDirectory($root);
    }
});

it('gives the action of a route to a Livewire component the methods Livewire runs of it as a page', function (): void {
    $route = static fn(string $uri, string $action): array => ['domain' => null, 'method' => 'GET|HEAD', 'uri' => $uri, 'name' => null, 'action' => $action, 'middleware' => []];
    $routes = json_encode([$route('dashboard', 'App\Livewire\Dashboard'), $route('export', 'App\Livewire\Export'), $route('posts', 'App\Http\PostController@index')], JSON_THROW_ON_ERROR);
    $root = temporaryProject([
        'artisan' => "<?php\n\necho " . var_export($routes, true) . ";\n",
        'app/Livewire/Dashboard.php' => "<?php\n\nnamespace App\\Livewire;\n\nclass Dashboard extends \\Livewire\\Component\n{\n    public function save() {}\n\n    public function render() {}\n}\n",
        'app/Livewire/Export.php' => "<?php\n\nnamespace App\\Livewire;\n\nclass Export extends \\Livewire\\Component\n{\n    public function __invoke() {}\n}\n",
        'app/Http/PostController.php' => "<?php\n\nnamespace App\\Http;\n\nclass PostController\n{\n    public function index() {}\n}\n",
    ]);

    try {
        $graph = collectIn($root, routeCollector())->graph;

        expect($graph->node(NodeId::action('App\Livewire\Dashboard', '__invoke'))?->attributes)->toBe(['class' => 'App\Livewire\Dashboard', 'method' => '__invoke', 'methods' => ['render', 'save'], 'in_project' => true])
            ->and($graph->node(NodeId::action('App\Livewire\Export', '__invoke'))?->attributes)->toBe(['class' => 'App\Livewire\Export', 'method' => '__invoke', 'in_project' => true])
            ->and($graph->node(NodeId::action('App\Http\PostController', 'index'))?->attributes)->toBe(['class' => 'App\Http\PostController', 'method' => 'index', 'in_project' => true]);
    } finally {
        removeDirectory($root);
    }
});

it('skips a malformed route entry with a notice', function (): void {
    expect(describeDiagnostics(collectInto('blog', routeCollector())->diagnostics->all()))
        ->toBe(['routes: Skipped a route:list entry without a method, uri or action.']);
});

it('fails as a whole when artisan cannot boot the project', function (): void {
    collectInto('broken', routeCollector());
})->throws(CollectorFailed::class, 'artisan route:list --json exited with code 1: Illuminate\Database\QueryException SQLSTATE[HY000] [2002] Connection refused');

/**
 * @return list<string> the routes read from what artisan route:list prints
 */
function routesFrom(string $output): array
{
    $root = temporaryProject([
        'artisan' => "<?php\n\necho file_get_contents(__DIR__ . '/route-list.txt');\n",
        'route-list.txt' => $output,
    ]);

    try {
        return array_map(
            static fn(Node $node): string => $node->label,
            collectIn($root, routeCollector())->graph->nodes(NodeKind::Route),
        );
    } finally {
        removeDirectory($root);
    }
}

it('finds the list of routes among whatever the project prints while it boots', function (string $output, array $routes): void {
    expect(routesFrom($output))->toBe($routes);
})->with([
    'after a byte order mark' => ["\u{FEFF}" . ROUTE_LIST . "\n", ['GET /posts']],
    'after an empty list a notice printed' => ["[]\n" . ROUTE_LIST . "\n[notice]\n", ['GET /posts']],
    'pretty-printed, with nested lists' => ["[\n    {\n        \"method\": \"GET|HEAD\",\n        \"uri\": \"posts\",\n        \"action\": \"Closure\",\n        \"middleware\": [\n            \"web\"\n        ]\n    }\n]\n", ['GET /posts']],
    'none, as Laravel 13 prints it' => ["[]\n", []],
]);

it('finds the list in one pass however many bracketed lines come first', function (): void {
    $noise = str_repeat("[2024-01-01 10:00:00] local.INFO: booting [cache]\n[\n", 20_000);
    $started = microtime(true);

    expect(routesFrom($noise . ROUTE_LIST . "\n"))->toBe(['GET /posts'])
        ->and(microtime(true) - $started)->toBeLessThan(5.0);
});
