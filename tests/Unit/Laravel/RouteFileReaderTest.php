<?php

declare(strict_types=1);

use Nexus\Diagnostics\Diagnostics;
use Nexus\Laravel\RegisteredRoutes;
use Nexus\Laravel\RouteRegistration;

/**
 * Reads route statements as a route file of a small project, whose controllers are
 * PostController, ShowHome and Admin\UserController.
 *
 * @param list<string> $versions the statements of each version of the file, after its imports
 *
 * @return list<RegisteredRoutes|null>
 */
function readRouteFiles(array $versions): array
{
    $controller = static fn(string $namespace, string $class): string => "<?php\n\nnamespace {$namespace};\n\nclass {$class}\n{\n}\n";
    $root = temporaryProject([
        'app/Http/Controllers/PostController.php' => $controller('App\Http\Controllers', 'PostController'),
        'app/Http/Controllers/ShowHome.php' => $controller('App\Http\Controllers', 'ShowHome'),
        'app/Http/Controllers/Admin/UserController.php' => $controller('App\Http\Controllers\Admin', 'UserController'),
    ]);

    try {
        $classes = services()->classIndexer()->index(services()->projectLoader()->load($root), new Diagnostics()->scope('classes'));

        return array_map(
            static fn(string $statements): ?RegisteredRoutes => services()->routeFileReader()->read(
                "<?php\n\nuse App\\Http\\Controllers\\Admin;\nuse App\\Http\\Controllers\\PostController;\nuse App\\Http\\Controllers\\ShowHome;\nuse Illuminate\\Support\\Facades\\Route;\n\n{$statements}\n",
                $classes,
            ),
            $versions,
        );
    } finally {
        removeDirectory($root);
    }
}

/**
 * @return list<string> each route as "Class@method:line"
 */
function routeActions(?RegisteredRoutes $routes): array
{
    return array_map(static fn(RouteRegistration $route): string => "{$route->action->class}@{$route->action->method}:{$route->line}", $routes->registrations ?? []);
}

it('reads the controller method each route statement routes to, as the router resolves it', function (string $statements, array $expected): void {
    $routes = readRouteFiles([$statements])[0];

    expect(routeActions($routes))->toBe($expected)
        ->and($routes?->other)->toBe([]);
})->with([
    'a callable array' => ["Route::get('/posts', [PostController::class, 'index'])->name('posts.index');", ['App\Http\Controllers\PostController@index:8']],
    'a controller named alone' => ["Route::get('/', ShowHome::class);", ['App\Http\Controllers\ShowHome@__invoke:8']],
    'match and fallback' => [
        "Route::match(['get', 'post'], '/search', [PostController::class, 'search']);\nRoute::fallback([PostController::class, 'missing']);",
        ['App\Http\Controllers\PostController@search:8', 'App\Http\Controllers\PostController@missing:9'],
    ],
    'strings and uses entries in namespace groups, nested' => [
        <<<'PHP'
            Route::group(['namespace' => 'App\Http\Controllers', 'prefix' => 'admin'], function () {
                Route::get('users', ['uses' => 'Admin\UserController@index', 'as' => 'users']);
                Route::group(['namespace' => 'Admin'], static function (): void {
                    Route::post('users', 'UserController@store');
                    Route::get('/', '\App\Http\Controllers\PostController@index');
                    Route::get('/legacy', [PostController::class, 'legacy']);
                });
            });
            PHP,
        [
            'App\Http\Controllers\Admin\UserController@index:9',
            'App\Http\Controllers\Admin\UserController@store:11',
            'App\Http\Controllers\PostController@index:12',
            'App\Http\Controllers\PostController@legacy:13',
        ],
    ],
    'method names in a controller group, and chained attributes' => [
        "Route::controller(PostController::class)->prefix('posts')->group(function () {\n    Route::get('/', 'index');\n    Route::post('/', 'store');\n});",
        ['App\Http\Controllers\PostController@index:9', 'App\Http\Controllers\PostController@store:10'],
    ],
    'a group of an arrow function' => [
        "Route::middleware('auth')->group(fn () => Route::get('/users', [Admin\\UserController::class, 'index']));",
        ['App\Http\Controllers\Admin\UserController@index:8'],
    ],
    'a resource with options and chained calls' => [
        "Route::resource('posts', PostController::class, ['except' => ['create', 'edit']])->only(['index', 'show', 'destroy']);",
        ['App\Http\Controllers\PostController@index:8', 'App\Http\Controllers\PostController@show:8', 'App\Http\Controllers\PostController@destroy:8'],
    ],
    'an API resource' => [
        "Route::apiResource('posts', PostController::class)->except('destroy');",
        ['App\Http\Controllers\PostController@index:8', 'App\Http\Controllers\PostController@store:8', 'App\Http\Controllers\PostController@show:8', 'App\Http\Controllers\PostController@update:8'],
    ],
    'resources, with methods given one by one' => [
        "Route::resources(['posts' => PostController::class, 'users' => Admin\\UserController::class], ['only' => 'index']);\nRoute::resource('photos', PostController::class)->except('create', 'edit', 'store', 'update');",
        [
            'App\Http\Controllers\PostController@index:8',
            'App\Http\Controllers\Admin\UserController@index:8',
            'App\Http\Controllers\PostController@index:9',
            'App\Http\Controllers\PostController@show:9',
            'App\Http\Controllers\PostController@destroy:9',
        ],
    ],
]);

it('keeps every other statement as code it does not read as routes', function (): void {
    $routes = readRouteFiles([<<<'PHP'
        Route::get('/up', fn () => 'ok');
        Route::view('/about', 'about');
        Route::get('/dynamic', $action);
        Route::namespace('Admin')->get('/users', 'UserController@index');
        Route::middleware('web')->group(base_path('routes/admin.php'));
        Route::group(['namespace' => $namespace], function () {
            Route::get('/', 'PostController@index');
        });
        foreach (['a', 'b'] as $page) {
            Route::get("/{$page}", [PostController::class, $page]);
        }
        PHP])[0];

    expect(routeActions($routes))->toBe([])
        ->and($routes?->other)->toHaveCount(7);
});

it('defines a route by its own code and the attributes of the groups around it, not by comments or layout', function (): void {
    [$first, $layout, $prefix, $other] = readRouteFiles([
        "Route::prefix('admin')->group(function () {\n    Route::get('/users', [Admin\\UserController::class, 'index']);\n    Route::get('/', ShowHome::class);\n});",
        "// Admin pages.\nRoute::prefix('admin')\n    ->group(function () {\n        Route::get('/users', [Admin\\UserController::class, 'index']); // all users\n\n        Route::get('/', ShowHome::class);\n    });",
        "Route::prefix('staff')->group(function () {\n    Route::get('/users', [Admin\\UserController::class, 'index']);\n    Route::get('/', ShowHome::class);\n});",
        "Route::prefix('admin')->group(function () {\n    Route::get('/users', [Admin\\UserController::class, 'index']);\n    Route::get('/', ShowHome::class)->name('home');\n});",
    ]);
    $definitions = static fn(?RegisteredRoutes $routes): array => array_map(static fn(RouteRegistration $route): string => $route->definition, $routes->registrations ?? []);

    expect($definitions($layout))->toBe($definitions($first))
        ->and($definitions($prefix)[0])->not->toBe($definitions($first)[0])
        ->and($definitions($prefix)[1])->not->toBe($definitions($first)[1])
        ->and($definitions($other)[0])->toBe($definitions($first)[0])
        ->and($definitions($other)[1])->not->toBe($definitions($first)[1]);
});

it('keeps the code of every statement in source order, as the router matches routes in it', function (): void {
    $routes = readRouteFiles([<<<'PHP'
        Route::resource('posts', PostController::class)->only('index', 'show');
        Route::get('/up', fn () => 'ok');
        Route::prefix('admin')->group(function () {
            Route::get('/', ShowHome::class);
        });
        PHP])[0];

    expect($routes?->statements)->toBe([
        "\\Illuminate\\Support\\Facades\\Route::resource('posts', \\App\\Http\\Controllers\\PostController::class)->only('index', 'show');",
        "\\Illuminate\\Support\\Facades\\Route::get('/up', fn() => 'ok');",
        "\\Illuminate\\Support\\Facades\\Route::prefix('admin')\n\\Illuminate\\Support\\Facades\\Route::get('/', \\App\\Http\\Controllers\\ShowHome::class);",
    ])->and(routeActions($routes))->toHaveCount(3);
});

it('reads nothing from code that does not parse', function (): void {
    expect(readRouteFiles(['Route::get(']))->toBe([null]);
});
