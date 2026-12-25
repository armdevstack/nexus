<?php

declare(strict_types=1);

use Nexus\Graph\Confidence;
use Nexus\Graph\Edge;
use Nexus\Graph\EdgeKind;
use Nexus\Graph\Graph;
use Nexus\Graph\Node;
use Nexus\Graph\NodeId;
use Nexus\Graph\NodeKind;
use Nexus\Graph\SourceLocation;
use Nexus\Laravel\MiddlewareNames;
use Nexus\Rules\Pattern;
use Nexus\Rules\RouteSelector;
use Nexus\Rules\Rule;
use Nexus\Rules\RuleChecker;
use Nexus\Rules\Violation;

/**
 * A graph of five routes: one lists users behind `auth`, one updates a user behind `auth` and
 * `can:update,user`, one deletes a user behind `auth` alone, one is a closure under admin, and
 * one goes to the controller of a package behind every middleware.
 */
function ruledGraph(): Graph
{
    $graph = new Graph();
    $graph->addNode(new Node(NodeId::model('App\Models\User'), NodeKind::Model, 'App\Models\User'));
    $graph->addNode(new Node(NodeId::table('users'), NodeKind::Table, 'users'));
    $graph->addEdge(new Edge(NodeId::model('App\Models\User'), NodeId::table('users'), EdgeKind::MapsTo, Confidence::Inferred));
    $routes = [
        ['GET', '/users', 'index', ['web', 'auth'], [EdgeKind::Uses]],
        ['PUT', '/users/{user}', 'update', ['web', 'auth', 'can:update,user'], [EdgeKind::Uses, EdgeKind::Writes]],
        ['DELETE', '/users/{user}', 'destroy', ['web', 'auth'], [EdgeKind::Uses, EdgeKind::Writes]],
    ];

    foreach ($routes as [$verb, $uri, $method, $middleware, $edges]) {
        $route = NodeId::route($verb, $uri);
        $action = NodeId::action('App\Http\Controllers\UserController', $method);
        $graph->addNode(new Node($route, NodeKind::Route, "{$verb} {$uri}", ['methods' => [$verb], 'middleware' => $middleware]));
        $graph->addNode(new Node($action, NodeKind::Action, "App\Http\Controllers\UserController@{$method}", [], new SourceLocation('app/Http/Controllers/UserController.php', 10)));
        $graph->addEdge(new Edge($route, $action, EdgeKind::RoutesTo, Confidence::Certain));

        foreach ($edges as $kind) {
            $graph->addEdge(new Edge($action, NodeId::model('App\Models\User'), $kind, Confidence::Certain, new SourceLocation('app/Http/Controllers/UserController.php', 12)));
        }
    }

    $graph->addNode(new Node(NodeId::route('POST', '/admin/reset'), NodeKind::Route, 'POST /admin/reset', ['methods' => ['POST'], 'middleware' => ['web']]));
    $graph->addNode(new Node(NodeId::route('GET', '/vendor/ping'), NodeKind::Route, 'GET /vendor/ping', ['methods' => ['GET'], 'middleware' => ['web', 'auth', 'verified', 'can:ping']]));
    $graph->addNode(new Node(NodeId::action('Vendor\PingController', 'show'), NodeKind::Action, 'Vendor\PingController@show', ['in_project' => false]));
    $graph->addEdge(new Edge(NodeId::route('GET', '/vendor/ping'), NodeId::action('Vendor\PingController', 'show'), EdgeKind::RoutesTo, Confidence::Certain));

    return $graph;
}

/**
 * The violations of the rule in {@see ruledGraph()}, each as its message, and the notes.
 *
 * @param list<string> $required
 * @param list<string> $anyOf
 *
 * @return array{list<string>, list<string>}
 */
function ruleViolations(RouteSelector $routes, array $required = [], array $anyOf = []): array
{
    $patterns = static fn(array $texts): array => array_map(static fn(string $text): Pattern => new Pattern($text), $texts);
    $result = new RuleChecker()->check(ruledGraph(), [new Rule('rule', $routes, $patterns($required), $patterns($anyOf))], new MiddlewareNames());

    return [array_map(static fn(Violation $violation): string => $violation->message(), $result->violations), $result->notes];
}

it('finds the routes a rule is about that lack the middleware it requires', function (RouteSelector $routes, array $required, array $anyOf, array $violations): void {
    expect(ruleViolations($routes, $required, $anyOf)[0])->toBe($violations);
})->with([
    'routes that write a model, named by its class' => [
        new RouteSelector(writes: ['App\Models\User']), ['can:*'], [],
        ['DELETE /users/{user} writes App\Models\User without the middleware can:*.'],
    ],
    'routes that write a model, named by its table' => [
        new RouteSelector(writes: ['users']), ['can:*'], [],
        ['DELETE /users/{user} writes App\Models\User without the middleware can:*.'],
    ],
    'routes that use a model' => [
        new RouteSelector(uses: ['app\models\user']), ['can:*'], [],
        ['DELETE /users/{user} uses App\Models\User without the middleware can:*.', 'GET /users uses App\Models\User without the middleware can:*.'],
    ],
    'routes by method, which need one of two middleware' => [
        new RouteSelector(methods: ['PUT', 'DELETE', 'POST']), [], ['can:*', 'role:admin'],
        ['DELETE /users/{user} is without one of the middleware can:*, role:admin.', 'POST /admin/reset is without one of the middleware can:*, role:admin.'],
    ],
    'routes by URI, with or without the leading slash' => [
        new RouteSelector(uris: [new Pattern('admin/*'), new Pattern('/nothing')]), ['auth', 'verified'], [],
        ['POST /admin/reset is without the middleware auth and the middleware verified.'],
    ],
    'routes that have a middleware' => [
        new RouteSelector(middleware: [new Pattern('auth')]), ['verified'], [],
        ['DELETE /users/{user} is without the middleware verified.', 'GET /users is without the middleware verified.', 'PUT /users/{user} is without the middleware verified.'],
    ],
    'every part of the selector at once' => [
        new RouteSelector(uris: [new Pattern('users/*')], methods: ['DELETE'], middleware: [new Pattern('web')], writes: ['users']), ['can:delete,*'], [],
        ['DELETE /users/{user} writes App\Models\User without the middleware can:delete,*.'],
    ],
    'a rule every route keeps' => [new RouteSelector(writes: ['users']), ['auth'], [], []],
]);

it('holds a route that must ask whether the user may: by a can middleware, or in its code', function (): void {
    $graph = ruledGraph();
    $destroy = $graph->node(NodeId::action('App\Http\Controllers\UserController', 'destroy'));
    $rule = new Rule('authorized', new RouteSelector(methods: ['PUT', 'DELETE', 'POST', 'GET']), authorization: true);
    $messages = static fn(Graph $graph): array => array_map(static fn(Violation $violation): string => $violation->message(), new RuleChecker()->check($graph, [$rule], new MiddlewareNames())->violations);

    expect($messages($graph))->toBe([
        'DELETE /users/{user} is without authorization, by a can middleware or in its code.',
        'GET /users is without authorization, by a can middleware or in its code.',
    ])
        ->and(new RuleChecker()->check($graph, [$rule], new MiddlewareNames())->notes)->toBe(['The rule authorized requires authorization, which 1 route whose action is a closure or outside the project may ask for in code Nexus does not read.']);

    $graph->addNode(new Node($destroy->id, $destroy->kind, $destroy->label, ['authorizes' => 'app/Http/Controllers/UserController.php:11'], $destroy->location));

    expect($messages($graph))->toBe(['GET /users is without authorization, by a can middleware or in its code.']);
});

it('counts the class of the can middleware as the middleware, with or without what it asks about', function (): void {
    expect(new Rule('a', new RouteSelector(), authorization: true)->missing(['web', 'Illuminate\Auth\Middleware\Authorize:update,post']))->toBe([])
        ->and(new Rule('a', new RouteSelector(), authorization: true)->missing(['web', 'App\Http\Middleware\Authorizes']))->toBe(['authorization, by a can middleware or in its code'])
        ->and(new Rule('a', new RouteSelector(), authorization: true)->missing(['Illuminate\Auth\Middleware\Authorize']))->toBe([])
        ->and(new Rule('a', new RouteSelector(), authorization: true)->missing(['can:update,post']))->toBe([])
        ->and(new Rule('a', new RouteSelector(), authorization: true)->missing(['auth'], true))->toBe([]);
});

it('carries the route, its action and the edge that makes the rule about it', function (): void {
    $violation = new RuleChecker()->check(ruledGraph(), [new Rule('writes-need-a-policy', new RouteSelector(writes: ['users']), [new Pattern('can:*')])], new MiddlewareNames())->violations[0];

    expect($violation->rule->name)->toBe('writes-need-a-policy')
        ->and($violation->route->id->value)->toBe('route:DELETE /users/{user}')
        ->and($violation->action?->id->value)->toBe('action:App\Http\Controllers\UserController@destroy')
        ->and((string) $violation->because?->evidence)->toBe('app/Http/Controllers/UserController.php:12')
        ->and($violation->missing)->toBe(['the middleware can:*']);
});

it('notes what keeps a rule from holding every route', function (): void {
    expect(ruleViolations(new RouteSelector(uris: [new Pattern('admin/*')], writes: ['users', 'invoices']), ['can:*'])[1])->toBe([
        'The rule rule names invoices, which is no model and no table of a model of the project, so no route matches it.',
        'The rule rule asks what the code of a route writes or uses, which Nexus cannot tell of 1 route whose action is a closure or outside the project.',
    ])
        ->and(ruleViolations(new RouteSelector(writes: ['users']), ['can:*'])[1])->toBe([
            'The rule rule asks what the code of a route writes or uses, which Nexus cannot tell of 2 routes whose actions are a closure or outside the project.',
        ])
        ->and(ruleViolations(new RouteSelector(methods: ['POST']), ['auth'])[1])->toBe([]);
});

/**
 * The aliases Laravel gives `auth` and `can`, as the router resolves them.
 */
function frameworkNames(bool $knowsFramework = true, array $unread = []): MiddlewareNames
{
    return new MiddlewareNames(
        $knowsFramework ? ['auth' => ['Illuminate\Auth\Middleware\Authenticate'], 'can' => ['Illuminate\Auth\Middleware\Authorize']] : [],
        $knowsFramework,
        $unread,
    );
}

it('matches a middleware that artisan route:list prints as its class by its alias, with its parameters', function (): void {
    $graph = new Graph();
    $middleware = ['api', 'Illuminate\Auth\Middleware\Authenticate:sanctum', 'Illuminate\Auth\Middleware\Authorize:update,user'];
    $graph->addNode(new Node(NodeId::route('PUT', '/users/{user}'), NodeKind::Route, 'PUT /users/{user}', ['methods' => ['PUT'], 'middleware' => $middleware]));
    $graph->addNode(new Node(NodeId::route('GET', '/users'), NodeKind::Route, 'GET /users', ['methods' => ['GET'], 'middleware' => ['api', 'Illuminate\Auth\Middleware\Authenticate:sanctum']]));
    $rules = [
        new Rule('login', new RouteSelector(middleware: [new Pattern('api')]), [new Pattern('auth:sanctum')]),
        new Rule('policy', new RouteSelector(middleware: [new Pattern('auth*')]), [new Pattern('can:update,*')]),
        new Rule('authorized', new RouteSelector(methods: ['PUT']), authorization: true),
    ];
    $messages = static fn(MiddlewareNames $names): array => array_map(static fn(Violation $violation): string => $violation->message(), new RuleChecker()->check($graph, $rules, $names)->violations);

    expect($messages(frameworkNames()))->toBe(['GET /users is without the middleware can:update,*.'])
        ->and($messages(frameworkNames(knowsFramework: false)))->toBe(['GET /users is without the middleware auth:sanctum.', 'PUT /users/{user} is without the middleware auth:sanctum.']);
});

it('notes the aliases it does not know, when a rule names a middleware', function (): void {
    $notes = static fn(Rule $rule, MiddlewareNames $names): array => new RuleChecker()->check(ruledGraph(), [$rule], $names)->notes;
    $login = new Rule('login', new RouteSelector(methods: ['POST']), [new Pattern('auth')]);

    expect($notes($login, frameworkNames(knowsFramework: false, unread: [new SourceLocation('bootstrap/app.php', 12), new SourceLocation('app/Http/Kernel.php', 40)])))->toBe([
        'Nexus found no vendor/laravel/framework to read the aliases Laravel gives its middleware from, so a rule that names one by such an alias, as auth or can:*, matches it only on a route that names it so; run composer install in the project first.',
        'Nexus cannot read the aliases of middleware given at bootstrap/app.php:12, app/Http/Kernel.php:40, so a rule that names a middleware by one of them may not match it.',
    ])
        ->and($notes(new Rule('nothing', new RouteSelector(methods: ['POST'])), frameworkNames(knowsFramework: false)))->toBe([])
        ->and($notes($login, frameworkNames()))->toBe([]);
});

it('matches a name whole, a star standing for any text', function (string $pattern, string $name, bool $matches): void {
    expect(new Pattern($pattern)->matches($name))->toBe($matches);
})->with([
    'the same name' => ['auth', 'auth', true],
    'a part of a name' => ['auth', 'auth:sanctum', false],
    'a star at the end' => ['can:*', 'can:update,post', true],
    'a star for nothing' => ['auth*', 'auth', true],
    'a star in the middle, across slashes' => ['api/*/comments', 'api/v1/posts/{post}/comments', true],
    'another case' => ['Auth', 'auth', false],
    'characters of a regular expression' => ['App\Http\Middleware\Admin.Only', 'App\Http\Middleware\AdminXOnly', false],
    'a class name' => ['App\Http\Middleware\*', 'App\Http\Middleware\EnsureAdmin', true],
]);
