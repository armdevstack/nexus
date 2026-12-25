<?php

declare(strict_types=1);

use Nexus\Analysis\AnalysisContext;
use Nexus\Analysis\Collector;
use Nexus\Diagnostics\Diagnostic;
use Nexus\Graph\Edge;
use Nexus\Graph\EdgeKind;
use Nexus\Graph\Graph;
use Nexus\Graph\Node;
use Nexus\Graph\NodeId;
use Nexus\Graph\NodeKind;
use Nexus\Graph\SourceLocation;

function actionGraph(): Graph
{
    return collectInto('blog', modelCollector(), routeCollector(), actionCollector())->graph;
}

/**
 * @return list<string>
 */
function actionDiagnostics(AnalysisContext $context): array
{
    return describeDiagnostics(array_values(array_filter(
        $context->diagnostics->all(),
        static fn(Diagnostic $diagnostic): bool => $diagnostic->source === 'actions',
    )));
}

it('links each project action to the models its code uses, certain on its controller and inferred beyond', function (): void {
    expect(describeEdges(actionGraph(), EdgeKind::Uses))->toBe([
        'action:App\Http\Controllers\ArchivedPostController@index -> model:App\Models\Post (certain)',
        'action:App\Http\Controllers\PostController@index -> model:App\Models\Post (certain)',
        'action:App\Http\Controllers\PostController@show -> model:App\Models\Comment (certain)',
        'action:App\Http\Controllers\PostController@show -> model:App\Models\Post (certain)',
        'action:App\Http\Controllers\PostController@show -> model:App\Models\PostTag (inferred)',
        'action:App\Http\Controllers\PostController@show -> model:App\Models\Tag (inferred)',
        'action:App\Http\Controllers\PostController@store -> model:App\Models\AuditLog (certain)',
        'action:App\Http\Controllers\PostController@store -> model:App\Models\Category (inferred)',
        'action:App\Http\Controllers\PostController@store -> model:App\Models\PinnedCategory (inferred)',
        'action:App\Http\Controllers\PostController@store -> model:App\Models\Post (certain)',
        'action:App\Http\Controllers\PostController@store -> model:App\Models\Tag (inferred)',
    ]);
});

it('links each action to the models whose rows its code writes, at the line of the call that writes', function (): void {
    $graph = actionGraph();

    expect(describeEdges($graph, EdgeKind::Writes))->toBe([
        'action:App\Http\Controllers\PostController@store -> model:App\Models\AuditLog (certain)',
        'action:App\Http\Controllers\PostController@store -> model:App\Models\PinnedCategory (inferred)',
        'action:App\Http\Controllers\PostController@store -> model:App\Models\Post (certain)',
    ])
        ->and(array_map(static fn(Edge $edge): string => (string) $edge->evidence, $graph->edges(EdgeKind::Writes)))->toBe([
            'app/Http/Controllers/PostController.php:42',
            'app/Services/PostPublisher.php:23',
            'app/Http/Controllers/PostController.php:24',
        ]);
});

it('keeps on each action where its code asks whether the user may, and null where it asks nowhere', function (): void {
    $root = temporaryProject([
        'app/Http/Controllers/PostController.php' => "<?php\n\nnamespace App\\Http\\Controllers;\n\nclass PostController\n{\n    public function update(\$post)\n    {\n        \$this->authorize('update', \$post);\n    }\n\n    public function index()\n    {\n        return [];\n    }\n}\n",
    ]);

    try {
        $context = collectIn($root, controllerActions('App\Http\Controllers\PostController', ['index', 'update'], 'app/Http/Controllers/PostController.php'), actionCollector());

        expect(describeNodes($context->graph, NodeKind::Action, ['authorizes']))->toBe([
            'action:App\Http\Controllers\PostController@index authorizes=',
            'action:App\Http\Controllers\PostController@update authorizes=app/Http/Controllers/PostController.php:9',
        ]);
    } finally {
        removeDirectory($root);
    }
});

it('points each use at the nearest line that names the model, in helpers and called classes too', function (): void {
    $graph = actionGraph();
    $evidence = static fn(string $method, string $model): string => (string) array_find(
        $graph->edgesFrom(NodeId::action('App\Http\Controllers\PostController', $method), EdgeKind::Uses),
        static fn(Edge $edge): bool => $edge->target->equals(NodeId::model($model)),
    )?->evidence;

    expect($evidence('show', 'App\Models\Post'))->toBe('app/Http/Controllers/PostController.php:31')
        ->and($evidence('show', 'App\Models\Comment'))->toBe('app/Http/Controllers/PostController.php:35')
        ->and($evidence('show', 'App\Models\Tag'))->toBe('app/Repositories/EloquentTagRepository.php:14')
        ->and($evidence('show', 'App\Models\PostTag'))->toBe('app/Repositories/EloquentTagRepository.php:19')
        ->and($evidence('store', 'App\Models\AuditLog'))->toBe('app/Http/Controllers/PostController.php:42')
        ->and($evidence('store', 'App\Models\PinnedCategory'))->toBe('app/Services/PostPublisher.php:23')
        ->and($evidence('store', 'App\Models\Category'))->toBe('app/Models/Post.php:16')
        ->and($evidence('store', 'App\Models\Tag'))->toBe('app/Jobs/RefreshTagCounts.php:15');
});

it('reads nothing for package actions and reports nothing for the fixture', function (): void {
    $context = collectInto('blog', modelCollector(), routeCollector(), actionCollector());

    expect($context->graph->edgesFrom(NodeId::action('Laravel\Sanctum\Http\Controllers\CsrfCookieController', 'show')))->toBe([])
        ->and(actionDiagnostics($context))->toBe([]);
});

/**
 * Stands in for the route collector: adds a project action for each method of the controller.
 *
 * @param list<string> $methods
 */
function controllerActions(string $controller, array $methods, string $file): Collector
{
    return new class ($controller, $methods, $file) implements Collector {
        /**
         * @param list<string> $methods
         */
        public function __construct(
            private readonly string $controller,
            private readonly array $methods,
            private readonly string $file,
        ) {}

        public function name(): string
        {
            return 'routes';
        }

        public function runsProjectCode(): bool
        {
            return false;
        }

        public function collect(AnalysisContext $context): void
        {
            foreach ($this->methods as $method) {
                $context->graph->addNode(new Node(
                    NodeId::action($this->controller, $method),
                    NodeKind::Action,
                    "{$this->controller}@{$method}",
                    ['class' => $this->controller, 'method' => $method, 'in_project' => true],
                    new SourceLocation($this->file, 9),
                ));
            }
        }
    };
}

it('reports an action whose method no project class declares', function (): void {
    $context = collectInto('blog', modelCollector(), controllerActions('App\Http\Controllers\PostController', ['export'], 'app/Http/Controllers/PostController.php'), actionCollector());

    expect($context->graph->edges(EdgeKind::Uses))->toBe([])
        ->and(actionDiagnostics($context))->toBe([
            'actions app/Http/Controllers/PostController.php:9: App\Http\Controllers\PostController@export is not declared in the class, its project parents or their traits (a package may declare it), so the models it uses are not read.',
        ]);
});

it('reads the models a Livewire page uses in the methods Livewire runs of it', function (): void {
    $routes = json_encode([['domain' => null, 'method' => 'GET|HEAD', 'uri' => 'invoices', 'name' => null, 'action' => 'App\Livewire\Invoices', 'middleware' => []]], JSON_THROW_ON_ERROR);
    $root = temporaryProject([
        'artisan' => "<?php\n\necho " . var_export($routes, true) . ";\n",
        'app/Models/Invoice.php' => "<?php\n\nnamespace App\\Models;\n\nuse Illuminate\\Database\\Eloquent\\Model;\n\nclass Invoice extends Model {}\n",
        'app/Livewire/Invoices.php' => "<?php\n\nnamespace App\\Livewire;\n\nuse App\\Models\\Invoice;\n\nclass Invoices extends \\Livewire\\Component\n{\n    public function archive(int \$id)\n    {\n        Invoice::find(\$id)?->delete();\n    }\n\n    public function render()\n    {\n        return view('livewire.invoices');\n    }\n}\n",
    ]);

    try {
        $context = collectIn($root, modelCollector(), routeCollector(), actionCollector());

        expect(describeEdges($context->graph, EdgeKind::Uses))->toBe(['action:App\Livewire\Invoices@__invoke -> model:App\Models\Invoice (certain)'])
            ->and((string) ($context->graph->edges(EdgeKind::Uses)[0]->evidence ?? null))->toBe('app/Livewire/Invoices.php:11')
            ->and(actionDiagnostics($context))->toBe([]);
    } finally {
        removeDirectory($root);
    }
});

it('reads the models an action uses in the traits of its controller', function (): void {
    $root = temporaryProject([
        'app/Models/Invoice.php' => "<?php\n\nnamespace App\\Models;\n\nuse Illuminate\\Database\\Eloquent\\Model;\n\nclass Invoice extends Model {}\n",
        'app/Http/Controllers/InvoiceController.php' => "<?php\n\nnamespace App\\Http\\Controllers;\n\nclass InvoiceController\n{\n    use Concerns\\ListsInvoices;\n\n    public function show(int \$id)\n    {\n        return \$this->find(\$id);\n    }\n}\n",
        'app/Http/Controllers/Concerns/ListsInvoices.php' => "<?php\n\nnamespace App\\Http\\Controllers\\Concerns;\n\nuse App\\Models\\Invoice;\n\ntrait ListsInvoices\n{\n    public function index()\n    {\n        return Invoice::all();\n    }\n\n    protected function find(int \$id)\n    {\n        return Invoice::find(\$id);\n    }\n}\n",
    ]);

    try {
        $context = collectIn($root, modelCollector(), controllerActions('App\Http\Controllers\InvoiceController', ['index', 'show'], 'app/Http/Controllers/InvoiceController.php'), actionCollector());
        $evidence = static fn(string $method): string => (string) ($context->graph->edgesFrom(NodeId::action('App\Http\Controllers\InvoiceController', $method), EdgeKind::Uses)[0]->evidence ?? null);

        expect(describeEdges($context->graph, EdgeKind::Uses))->toBe([
            'action:App\Http\Controllers\InvoiceController@index -> model:App\Models\Invoice (certain)',
            'action:App\Http\Controllers\InvoiceController@show -> model:App\Models\Invoice (certain)',
        ])
            ->and($evidence('index'))->toBe('app/Http/Controllers/Concerns/ListsInvoices.php:11')
            ->and($evidence('show'))->toBe('app/Http/Controllers/Concerns/ListsInvoices.php:16')
            ->and(actionDiagnostics($context))->toBe([]);
    } finally {
        removeDirectory($root);
    }
});
