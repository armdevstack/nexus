<?php

declare(strict_types=1);

use Nexus\Coverage\CoveredTest;
use Nexus\Coverage\TestCoverage;
use Nexus\Diagnostics\Diagnostics;
use Nexus\Graph\Graph;
use Nexus\Graph\SourceLocation;
use Nexus\Impact\Affected;
use Nexus\Impact\ChangeSet;
use Nexus\Impact\CodeChange;
use Nexus\Impact\SelectedTest;
use Nexus\Impact\ViewChange;
use Nexus\Laravel\ViewRender;

/**
 * @return array<string, string> a blog whose post pages share a layout with a Livewire search
 *                               and a navigation that embeds a Livewire counter, whose template
 *                               may call any of its methods: the list uses
 *                               a class component, whose template may call a method that asks a
 *                               service, an anonymous one and one of a package, a
 *                               post is rendered by a service, a report by a name built at
 *                               runtime, and a page by a name nothing is written of; a digest
 *                               mail includes a view by such a name
 */
function viewBlog(): array
{
    $routes = json_encode(array_map(
        static fn(string $action): array => ['domain' => null, 'method' => 'GET|HEAD', 'uri' => strtolower(str_replace(['App\Http\Controllers\\', 'Controller@'], ['', '/'], $action)), 'name' => null, 'action' => $action, 'middleware' => ['web']],
        ['App\Http\Controllers\PostController@index', 'App\Http\Controllers\PostController@show', 'App\Http\Controllers\ReportController@show', 'App\Http\Controllers\PageController@show'],
    ), JSON_THROW_ON_ERROR);
    $class = static fn(string $namespace, string $name, string $body, string $uses = ''): string => "<?php\n\nnamespace {$namespace};\n{$uses}\nclass {$name}\n{\n{$body}\n}\n";

    return [
        'artisan' => "<?php\n\necho " . var_export($routes, true) . ";\n",
        'app/Http/Controllers/PostController.php' => $class('App\Http\Controllers', 'PostController', "    public function index()\n    {\n        return view('posts.index');\n    }\n\n    public function show(Pages \$pages)\n    {\n        return \$pages->post();\n    }", "\nuse App\\Services\\Pages;\n"),
        'app/Http/Controllers/ReportController.php' => $class('App\Http\Controllers', 'ReportController', "    public function show(string \$type)\n    {\n        return view(\"reports.{\$type}\");\n    }"),
        'app/Http/Controllers/PageController.php' => $class('App\Http\Controllers', 'PageController', "    public function show(\$page)\n    {\n        return view(\$page->template);\n    }"),
        'app/Services/Pages.php' => $class('App\Services', 'Pages', "    public function post()\n    {\n        return View::make('posts.show');\n    }", "\nuse Illuminate\\Support\\Facades\\View;\n"),
        'app/View/Components/Alert.php' => "<?php\n\nnamespace App\\View\\Components;\n\nuse App\\Services\\Theme;\n\nclass Alert extends \\Illuminate\\View\\Component\n{\n    public function render()\n    {\n        return view('components.alert-box');\n    }\n\n    public function classes(Theme \$theme)\n    {\n        return \$theme->alert();\n    }\n\n    private function unused() {}\n}\n",
        'app/Services/Theme.php' => $class('App\Services', 'Theme', "    public function alert()\n    {\n        return 'alert';\n    }"),
        'app/Livewire/Posts/Counter.php' => "<?php\n\nnamespace App\\Livewire\\Posts;\n\nclass Counter extends \\Livewire\\Component\n{\n    public function render()\n    {\n        return view('livewire.posts.counter-panel');\n    }\n\n    private function total()\n    {\n        return 3;\n    }\n}\n",
        'app/Livewire/Search.php' => $class('App\Livewire', 'Search', '    public string $query = \'\';'),
        'resources/views/layouts/app.blade.php' => "@include('partials.nav')\n@yield('content')\n<livewire:search />\n",
        'resources/views/partials/nav.blade.php' => "<nav><livewire:posts.counter /></nav>\n",
        'resources/views/posts/index.blade.php' => "@extends('layouts.app')\n\n@section('content')\n    <x-alert />\n    <x-badge />\n    <x-heroicon-o-check />\n@endsection\n",
        'resources/views/posts/show.blade.php' => "@extends('layouts.app')\n\n@section('content')\n    <h1>{{ \$post->title }}</h1>\n@endsection\n",
        'resources/views/emails/digest.blade.php' => "@include(\$partial)\n@include('posts.meta', ['date' => {{ \$date }}])\n",
        'resources/views/components/alert-box.blade.php' => "<div>Alert</div>\n",
        'resources/views/components/badge.blade.php' => "<span>New</span>\n",
        'resources/views/livewire/posts/counter-panel.blade.php' => "<span>{{ \$count }}</span>\n",
        'resources/views/livewire/search.blade.php' => "<input wire:model=\"query\">\n",
        'resources/views/reports/sales.blade.php' => "<table></table>\n",
    ];
}

it('reads what each view renders in turn, through its directives and components, and notes what it cannot follow', function (): void {
    $root = temporaryProject(viewBlog());

    try {
        $context = collectIn($root);
        $diagnostics = new Diagnostics();
        $calls = callGraph($context->project, $context->classes);
        $views = services()->viewsReader()->read($context->classes, $context->project, $calls, $diagnostics->scope('views'));
        $names = static fn(array $renders): array => array_map(static fn(ViewRender $render): string => $render->name . ($render->isPrefix ? '*' : ''), $renders);

        expect(array_map($names, $views->includes))->toBe([
            'components.alert-box' => [],
            'components.badge' => [],
            'emails.digest' => ['*'],
            'layouts.app' => ['partials.nav', 'livewire.search'],
            'livewire.posts.counter-panel' => [],
            'livewire.search' => [],
            'partials.nav' => ['livewire.posts.counter-panel'],
            'posts.index' => ['layouts.app', 'components.alert-box', 'components.badge'],
            'posts.show' => ['layouts.app'],
            'reports.sales' => [],
        ])
            ->and($views->components)->toBe([
                'components.alert-box' => [],
                'components.badge' => [],
                'emails.digest' => [],
                'layouts.app' => ['App\Livewire\Search'],
                'livewire.posts.counter-panel' => [],
                'livewire.search' => [],
                'partials.nav' => ['App\Livewire\Posts\Counter'],
                'posts.index' => ['App\View\Components\Alert'],
                'posts.show' => [],
                'reports.sales' => [],
            ])
            ->and(array_keys($views->renderers->byMethod))->toBe([
                'app\http\controllers\pagecontroller::show',
                'app\http\controllers\postcontroller::index',
                'app\http\controllers\reportcontroller::show',
                'app\livewire\posts\counter::render',
                'app\services\pages::post',
                'app\view\components\alert::render',
            ])
            ->and($views->rendering('livewire.posts.counter-panel'))->toBe([
                ['livewire.posts.counter-panel'],
                // The digest includes a view whose name is built at runtime, which may be any.
                ['livewire.posts.counter-panel', 'emails.digest'],
                ['livewire.posts.counter-panel', 'partials.nav'],
                ['livewire.posts.counter-panel', 'partials.nav', 'layouts.app'],
                ['livewire.posts.counter-panel', 'partials.nav', 'layouts.app', 'posts.index'],
                ['livewire.posts.counter-panel', 'partials.nav', 'layouts.app', 'posts.show'],
            ])
            ->and(describeDiagnostics($diagnostics->all()))->toBe([
                'views app/Http/Controllers/PageController.php:9: App\Http\Controllers\PageController::show() renders a view whose name is built at runtime. A change to any view counts as reaching it.',
                'views resources/views/emails/digest.blade.php:1: This view renders a view whose name is built at runtime. A change to any view counts as reaching it.',
                'views resources/views/emails/digest.blade.php:2: Cannot read the PHP of this Blade directive, block or echo; the view it renders is not followed.',
                'views resources/views/posts/index.blade.php:6: Cannot find the class or view of <x-heroicon-o-check> in the project; what it renders is not followed.',
            ]);
    } finally {
        removeDirectory($root);
    }
});

it('follows a changed view to the actions that render it, sure only of an action that names it itself', function (string $view, array $expected): void {
    $root = temporaryProject(viewBlog());

    try {
        $context = collectIn($root, routeCollector(), actionCollector());
        $affected = services()->propagator()->propagate(
            new ChangeSet(views: [new ViewChange($view, new SourceLocation('resources/views/changed.blade.php', 1))]),
            $context->graph,
            $context->classes,
            projectFacts($context->graph, $context->classes, $context->project),
        );
        $actions = array_filter($affected, static fn(Affected $affected): bool => str_starts_with($affected->node->id->value, 'action:'));

        expect(array_values(array_map(static fn(Affected $affected): string => "{$affected->node->label} ({$affected->confidence->value}) from " . implode(' > ', array_slice($affected->path, 0, -1)), $actions)))->toBe($expected);
    } finally {
        removeDirectory($root);
    }
})->with([
    'a view an action names itself' => ['posts.index', [
        'App\Http\Controllers\PageController@show (inferred) from view:posts.index',
        'App\Http\Controllers\PostController@index (certain) from view:posts.index',
    ]],
    'a view a service renders' => ['posts.show', [
        'App\Http\Controllers\PageController@show (inferred) from view:posts.show',
        'App\Http\Controllers\PostController@show (inferred) from view:posts.show',
    ]],
    'a view a class component renders' => ['components.alert-box', [
        'App\Http\Controllers\PageController@show (inferred) from view:components.alert-box',
        'App\Http\Controllers\PostController@index (inferred) from view:components.alert-box > view:posts.index',
    ]],
    'a view of a Livewire component in the layout' => ['livewire.posts.counter-panel', [
        'App\Http\Controllers\PageController@show (inferred) from view:livewire.posts.counter-panel',
        'App\Http\Controllers\PostController@index (inferred) from view:livewire.posts.counter-panel > view:partials.nav > view:layouts.app > view:posts.index',
        'App\Http\Controllers\PostController@show (inferred) from view:livewire.posts.counter-panel > view:partials.nav > view:layouts.app > view:posts.show',
    ]],
    'a view a name built at runtime may be' => ['reports.sales', [
        'App\Http\Controllers\PageController@show (inferred) from view:reports.sales',
        'App\Http\Controllers\ReportController@show (inferred) from view:reports.sales',
    ]],
]);

it('follows changed code a component runs to the actions that render the views that use it, never sure of them', function (CodeChange $change, array $expected): void {
    $root = temporaryProject(viewBlog());

    try {
        $context = collectIn($root, routeCollector(), actionCollector());
        $affected = services()->propagator()->propagate(new ChangeSet(code: [$change]), $context->graph, $context->classes, projectFacts($context->graph, $context->classes, $context->project));
        $actions = array_filter($affected, static fn(Affected $affected): bool => str_starts_with($affected->node->id->value, 'action:'));

        expect(array_values(array_map(static fn(Affected $affected): string => "{$affected->node->label} ({$affected->confidence->value}) from " . implode(' > ', array_slice($affected->path, 0, -1)), $actions)))->toBe($expected);
    } finally {
        removeDirectory($root);
    }
})->with([
    'the render() Blade runs' => [CodeChange::inMethod('App\View\Components\Alert', 'render', new SourceLocation('app/View/Components/Alert.php', 11)), [
        'App\Http\Controllers\PageController@show (inferred) from code:App\View\Components\Alert::render > view:posts.index',
        'App\Http\Controllers\PostController@index (inferred) from code:App\View\Components\Alert::render > view:posts.index',
    ]],
    'a public method the template may call' => [CodeChange::inMethod('App\View\Components\Alert', 'classes', new SourceLocation('app/View/Components/Alert.php', 16)), [
        'App\Http\Controllers\PageController@show (inferred) from code:App\View\Components\Alert::classes > view:posts.index',
        'App\Http\Controllers\PostController@index (inferred) from code:App\View\Components\Alert::classes > view:posts.index',
    ]],
    'a method of a service such a method calls' => [CodeChange::inMethod('App\Services\Theme', 'alert', new SourceLocation('app/Services/Theme.php', 9)), [
        'App\Http\Controllers\PageController@show (inferred) from code:App\Services\Theme::alert > view:posts.index',
        'App\Http\Controllers\PostController@index (inferred) from code:App\Services\Theme::alert > view:posts.index',
    ]],
    'the body of the component' => [CodeChange::inBody('App\View\Components\Alert', new SourceLocation('app/View/Components/Alert.php', 7)), [
        'App\Http\Controllers\PageController@show (inferred) from code:App\View\Components\Alert > view:posts.index',
        'App\Http\Controllers\PostController@index (inferred) from code:App\View\Components\Alert > view:posts.index',
    ]],
    'a private method nothing calls' => [CodeChange::inMethod('App\View\Components\Alert', 'unused', new SourceLocation('app/View/Components/Alert.php', 21)), []],
    'a private method the template of a Livewire component may call' => [CodeChange::inMethod('App\Livewire\Posts\Counter', 'total', new SourceLocation('app/Livewire/Posts/Counter.php', 12)), [
        'App\Http\Controllers\PageController@show (inferred) from code:App\Livewire\Posts\Counter::total > view:partials.nav',
        'App\Http\Controllers\PostController@index (inferred) from code:App\Livewire\Posts\Counter::total > view:partials.nav > view:layouts.app > view:posts.index',
        'App\Http\Controllers\PostController@show (inferred) from code:App\Livewire\Posts\Counter::total > view:partials.nav > view:layouts.app > view:posts.show',
    ]],
]);

it('picks the tests that ran a method that renders a changed view, itself or through other views', function (): void {
    $root = temporaryProject(viewBlog());

    try {
        $context = collectIn($root);
        $coverage = new TestCoverage(
            [
                't1' => new CoveredTest('t1', 'it lists the posts', 'tests/PostTest.php'),
                't2' => new CoveredTest('t2', 'it shows a report', 'tests/ReportTest.php'),
                't3' => new CoveredTest('t3', 'it shows a post', 'tests/PostTest.php'),
            ],
            ['app\http\controllers\postcontroller::index' => ['t1'], 'app\http\controllers\reportcontroller::show' => ['t2'], 'app\services\pages::post' => ['t3']],
            ['app/Http/Controllers/PostController.php' => ['t1'], 'app/Http/Controllers/ReportController.php' => ['t2'], 'app/Services/Pages.php' => ['t3'], 'app/Http/Controllers/PageController.php' => []],
        );
        $changes = new ChangeSet(views: [
            new ViewChange('components.badge', new SourceLocation('resources/views/components/badge.blade.php', 1)),
            new ViewChange('posts.index', new SourceLocation('resources/views/posts/index.blade.php', 4)),
            new ViewChange('reports.sales', new SourceLocation('resources/views/reports/sales.blade.php', 1)),
        ]);
        $facts = projectFacts($context->graph, $context->classes, $context->project);
        $selection = services()->testSelector()->select(analysisResult($context->project, new Graph(), classes: $context->classes), $changes, [], $coverage, $facts);

        expect(array_map(static fn(SelectedTest $selected): string => "{$selected->test->name}, {$selected->confidence->value}, {$selected->because}", $selection->tests))->toBe([
            'it lists the posts, observed, ran App\Http\Controllers\PostController::index, which renders posts.index',
            'it shows a report, inferred, ran App\Http\Controllers\ReportController::show, which renders a view whose name is built at runtime, reports.sales perhaps',
        ])->and($selection->untested)->toBe(['App\Http\Controllers\PageController::show'])
            ->and($selection->notCovered)->toBe([]);
    } finally {
        removeDirectory($root);
    }
});

it('says that no report covers a view no method of the project renders', function (): void {
    $root = temporaryProject(['resources/views/errors/404.blade.php' => "<h1>Not found</h1>\n"]);

    try {
        $context = collectIn($root);
        $changes = new ChangeSet(views: [new ViewChange('errors.404', new SourceLocation('resources/views/errors/404.blade.php', 1))]);
        $selection = services()->testSelector()->select(analysisResult($context->project, new Graph(), classes: $context->classes), $changes, [], new TestCoverage([], [], []), projectFacts($context->graph, $context->classes, $context->project));

        expect($selection->tests)->toBe([])
            ->and($selection->notCovered)->toBe(['resources/views/errors/404.blade.php']);
    } finally {
        removeDirectory($root);
    }
});

it('finds anonymous components in the directories a provider registers, and notes one it cannot follow', function (): void {
    $root = temporaryProject([
        'app/Providers/BladeServiceProvider.php' => "<?php\n\nnamespace App\\Providers;\n\nuse Illuminate\\Support\\Facades\\Blade;\n\nclass BladeServiceProvider\n{\n    public function boot(): void\n    {\n        Blade::anonymousComponentPath(__DIR__ . '/../../resources/views/blade');\n        Blade::anonymousComponentPath(base_path('packages/ui/views'), 'ui');\n        Blade::anonymousComponentPath(\$this->path);\n    }\n}\n",
        'resources/views/home.blade.php' => "<x-button />\n<x-ui::badge />\n",
        'resources/views/blade/button.blade.php' => "<button></button>\n",
    ]);

    try {
        $context = collectIn($root);
        $diagnostics = new Diagnostics();
        $calls = callGraph($context->project, $context->classes);
        $views = services()->viewsReader()->read($context->classes, $context->project, $calls, $diagnostics->scope('views'));

        expect(array_map(static fn(ViewRender $render): string => $render->name, $views->includes['home']))->toBe(['blade.button'])
            ->and(describeDiagnostics($diagnostics->all()))->toBe([
                'views app/Providers/BladeServiceProvider.php:12: Nexus reads the views in resources/views only, so the anonymous Blade components in packages/ui/views are not found.',
                'views app/Providers/BladeServiceProvider.php:13: Cannot read the directory this registers for anonymous Blade components; the components in it are not found.',
                'views resources/views/home.blade.php:2: Cannot find the class or view of <x-ui::badge> in the project; what it renders is not followed.',
            ]);
    } finally {
        removeDirectory($root);
    }
});

it('follows a component a view names by its class, and notes one it cannot find', function (): void {
    $class = static fn(string $name): string => "<?php\n\nnamespace App\\View\\Components;\n\nclass {$name}\n{\n    public function render()\n    {\n        return view('components.alert-box');\n    }\n}\n";
    $root = temporaryProject([
        'app/View/Components/Alert.php' => $class('Alert'),
        'resources/views/components/alert-box.blade.php' => "<div>Alert</div>\n",
        'resources/views/posts/card.blade.php' => "@component(App\\View\\Components\\Alert::class, 'alert')\n@endcomponent\n@component('App\\View\\Components\\Missing')\n@endcomponent\n",
    ]);

    try {
        $context = collectIn($root);
        $diagnostics = new Diagnostics();
        $calls = callGraph($context->project, $context->classes);
        $views = services()->viewsReader()->read($context->classes, $context->project, $calls, $diagnostics->scope('views'));

        expect(array_map(static fn(ViewRender $render): string => $render->name, $views->includes['posts.card']))->toBe(['components.alert-box'])
            ->and(describeDiagnostics($diagnostics->all()))->toBe([
                'views resources/views/posts/card.blade.php:3: Cannot find the class or view of @component(App\View\Components\Missing) in the project; what it renders is not followed.',
            ]);
    } finally {
        removeDirectory($root);
    }
});

it('follows the string a component returns from render(), a view name or Blade, and notes a render() it cannot read', function (): void {
    $component = static fn(string $namespace, string $name, string $render): string => "<?php\n\nnamespace {$namespace};\n\nclass {$name}\n{\n    public function render()\n    {\n{$render}\n    }\n}\n";
    $root = temporaryProject([
        'app/View/Components/Alert.php' => $component('App\View\Components', 'Alert', "        return 'components.alert-box';"),
        'app/View/Components/Card.php' => $component('App\View\Components', 'Card', "        return <<<'blade'\n            <div>\n                @include('partials.icon')\n                <x-badge />\n                <x-tree />\n                <x-missing />\n            </div>\n            blade;"),
        'app/View/Components/Tree.php' => $component('App\View\Components', 'Tree', "        return <<<'blade'\n            <ul><x-tree /></ul>\n            blade;"),
        'app/View/Components/Chart.php' => $component('App\View\Components', 'Chart', '        return $this->template;'),
        'app/Livewire/Counter.php' => $component('App\Livewire', 'Counter', "        return <<<'HTML'\n            <div>@include('partials.icon')</div>\n            HTML;"),
        'resources/views/components/alert-box.blade.php' => "<div>Alert</div>\n",
        'resources/views/components/badge.blade.php' => "<span>New</span>\n",
        'resources/views/partials/icon.blade.php' => "<i></i>\n",
        'resources/views/home.blade.php' => "<x-alert />\n<x-card />\n<x-chart />\n<livewire:counter />\n",
    ]);

    try {
        $context = collectIn($root);
        $diagnostics = new Diagnostics();
        $calls = callGraph($context->project, $context->classes);
        $views = services()->viewsReader()->read($context->classes, $context->project, $calls, $diagnostics->scope('views'));

        expect(array_map(static fn(ViewRender $render): string => "{$render->name}:{$render->line}", $views->includes['home']))->toBe([
            'components.alert-box:9',
            'partials.icon:11',
            'components.badge:12',
            'partials.icon:10',
        ])
            ->and(describeDiagnostics($diagnostics->all()))->toBe([
                'views app/View/Components/Card.php:14: Cannot find the class or view of <x-missing> in the project; what it renders is not followed.',
                'views app/View/Components/Chart.php:5: Cannot tell which view App\View\Components\Chart::render() renders; what the component renders is not followed.',
            ]);
    } finally {
        removeDirectory($root);
    }
});

it('notes a changed view that no method it reads renders', function (): void {
    $root = temporaryProject([
        'app/Http/Controllers/HomeController.php' => "<?php\n\nnamespace App\\Http\\Controllers;\n\nclass HomeController\n{\n    public function index()\n    {\n        return view('home');\n    }\n}\n",
        'resources/views/home.blade.php' => "@include('partials.nav')\n",
        'resources/views/partials/nav.blade.php' => "<nav></nav>\n",
        'resources/views/errors/404.blade.php' => "<h1>Not found</h1>\n",
    ]);
    $change = static fn(string $view, string $path): ViewChange => new ViewChange($view, new SourceLocation($path, 1));

    try {
        $context = collectIn($root);
        $diagnostics = new Diagnostics();
        $calls = callGraph($context->project, $context->classes);
        services()->viewsReader()->read($context->classes, $context->project, $calls, $diagnostics->scope('views'), [
            $change('partials.nav', 'resources/views/partials/nav.blade.php'),
            $change('errors.404', 'resources/views/errors/404.blade.php'),
        ]);

        expect(describeDiagnostics($diagnostics->all()))->toBe([
            'views resources/views/errors/404.blade.php:1: No method Nexus reads renders the view errors.404, itself or through other views, so its change reaches no action. A route closure, Route::view(), the framework (an error page, a mail) or a package may render it.',
        ]);
    } finally {
        removeDirectory($root);
    }
});

it('reads the Blade view of a name before a PHP view of the same name, as Laravel finds them', function (): void {
    $root = temporaryProject([
        'resources/views/posts/card.blade.php' => "@include('partials.title')\n",
        'resources/views/posts/card.php' => "<?php echo view('partials.legacy'); ?>\n",
        'resources/views/partials/title.blade.php' => "<h2></h2>\n",
        'resources/views/partials/legacy.php' => "<h2></h2>\n",
    ]);

    try {
        $context = collectIn($root);
        $calls = callGraph($context->project, $context->classes);
        $views = services()->viewsReader()->read($context->classes, $context->project, $calls, new Diagnostics()->scope('views'));

        expect(array_map(static fn(ViewRender $render): string => $render->name, $views->includes['posts.card']))->toBe(['partials.title']);
    } finally {
        removeDirectory($root);
    }
});

it('is sure of no action that renders a changed view as one of the views it may choose', function (): void {
    $controller = "<?php\n\nnamespace App\\Http\\Controllers;\n\nuse Illuminate\\Support\\Facades\\View;\n\nclass HomeController\n{\n    public function index()\n    {\n        return View::first(['custom.home', 'home']);\n    }\n}\n";
    $routes = json_encode([['domain' => null, 'method' => 'GET|HEAD', 'uri' => '/', 'name' => null, 'action' => 'App\Http\Controllers\HomeController@index', 'middleware' => ['web']]], JSON_THROW_ON_ERROR);
    $root = temporaryProject([
        'artisan' => "<?php\n\necho " . var_export($routes, true) . ";\n",
        'app/Http/Controllers/HomeController.php' => $controller,
        'resources/views/home.blade.php' => "<h1>Home</h1>\n",
    ]);

    try {
        $context = collectIn($root, routeCollector(), actionCollector());
        $affected = services()->propagator()->propagate(
            new ChangeSet(views: [new ViewChange('home', new SourceLocation('resources/views/home.blade.php', 1))]),
            $context->graph,
            $context->classes,
            projectFacts($context->graph, $context->classes, $context->project),
        );
        $actions = array_values(array_filter($affected, static fn(Affected $affected): bool => str_starts_with($affected->node->id->value, 'action:')));

        expect(array_map(static fn(Affected $affected): string => "{$affected->node->label} ({$affected->confidence->value})", $actions))->toBe(['App\Http\Controllers\HomeController@index (inferred)']);
    } finally {
        removeDirectory($root);
    }
});

it('says which view renders the changed one in turn when it picks a test for it', function (): void {
    $root = temporaryProject(viewBlog());

    try {
        $context = collectIn($root);
        $coverage = new TestCoverage(
            ['t1' => new CoveredTest('t1', 'it lists the posts', 'tests/PostTest.php')],
            ['app\http\controllers\postcontroller::index' => ['t1']],
            ['app/Http/Controllers/PostController.php' => ['t1'], 'app/Http/Controllers/PageController.php' => []],
        );
        $changes = new ChangeSet(views: [new ViewChange('components.badge', new SourceLocation('resources/views/components/badge.blade.php', 1))]);
        $selection = services()->testSelector()->select(analysisResult($context->project, new Graph(), classes: $context->classes), $changes, [], $coverage, projectFacts($context->graph, $context->classes, $context->project));

        expect(array_map(static fn(SelectedTest $selected): string => "{$selected->test->name}, {$selected->confidence->value}, {$selected->because}", $selection->tests))->toBe([
            'it lists the posts, inferred, ran App\Http\Controllers\PostController::index, which renders posts.index, which renders components.badge in turn',
        ]);
    } finally {
        removeDirectory($root);
    }
});

it('follows a changed mail view to the action that sends the mail', function (): void {
    $routes = json_encode([['domain' => null, 'method' => 'POST', 'uri' => 'invoices', 'name' => null, 'action' => 'App\Http\Controllers\InvoiceController@store', 'middleware' => ['web']]], JSON_THROW_ON_ERROR);
    $root = temporaryProject([
        'artisan' => "<?php\n\necho " . var_export($routes, true) . ";\n",
        'app/Http/Controllers/InvoiceController.php' => "<?php\n\nnamespace App\\Http\\Controllers;\n\nuse App\\Mail\\InvoiceMail;\nuse Illuminate\\Support\\Facades\\Mail;\n\nclass InvoiceController\n{\n    public function store()\n    {\n        Mail::to('billing@example.com')->send(new InvoiceMail());\n    }\n}\n",
        'app/Mail/InvoiceMail.php' => "<?php\n\nnamespace App\\Mail;\n\nuse Illuminate\\Mail\\Mailable;\nuse Illuminate\\Mail\\Mailables\\Content;\n\nclass InvoiceMail extends Mailable\n{\n    public function content(): Content\n    {\n        return new Content(markdown: 'mail.invoice');\n    }\n}\n",
        'resources/views/mail/invoice.blade.php' => "<x-mail::message>\nYour invoice\n</x-mail::message>\n",
    ]);

    try {
        $context = collectIn($root, routeCollector(), actionCollector());
        $affected = services()->propagator()->propagate(
            new ChangeSet(views: [new ViewChange('mail.invoice', new SourceLocation('resources/views/mail/invoice.blade.php', 2))]),
            $context->graph,
            $context->classes,
            projectFacts($context->graph, $context->classes, $context->project),
        );
        $actions = array_values(array_filter($affected, static fn(Affected $affected): bool => str_starts_with($affected->node->id->value, 'action:')));

        expect(array_map(static fn(Affected $affected): string => "{$affected->node->label} ({$affected->confidence->value})", $actions))->toBe(['App\Http\Controllers\InvoiceController@store (inferred)']);
    } finally {
        removeDirectory($root);
    }
});
