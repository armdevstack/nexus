<?php

declare(strict_types=1);

use Nexus\Diagnostics\Diagnostics;
use Nexus\Graph\SourceLocation;
use Nexus\Laravel\MiddlewareNames;

/**
 * The method of Laravel 13 that gives the aliases of its middleware, as the framework's
 * `Illuminate\Foundation\Configuration\Middleware` declares it.
 */
const FRAMEWORK_MIDDLEWARE = <<<'PHP'
    <?php

    namespace Illuminate\Foundation\Configuration;

    class Middleware
    {
        protected function defaultAliases()
        {
            $aliases = [
                'auth' => \Illuminate\Auth\Middleware\Authenticate::class,
                'can' => \Illuminate\Auth\Middleware\Authorize::class,
                'throttle' => $this->throttleWithRedis
                    ? \Illuminate\Routing\Middleware\ThrottleRequestsWithRedis::class
                    : \Illuminate\Routing\Middleware\ThrottleRequests::class,
                'verified' => \Illuminate\Auth\Middleware\EnsureEmailIsVerified::class,
            ];

            if (class_exists(\Spark\Http\Middleware\VerifyBillableIsSubscribed::class)) {
                $aliases['subscribed'] = \Spark\Http\Middleware\VerifyBillableIsSubscribed::class;
            }

            return $aliases;
        }

        public function priority(array $priority)
        {
            $this->priority = ['not' => 'an alias'];
        }
    }
    PHP;

/**
 * @param array<string, string> $files path => source
 */
function middlewareNamesIn(array $files): MiddlewareNames
{
    $root = temporaryProject($files);

    try {
        $project = services()->projectLoader()->load($root);

        return services()->middlewareAliases()->read(services()->classIndexer()->index($project, new Diagnostics()->scope('classes')), $project);
    } finally {
        removeDirectory($root);
    }
}

it('reads the aliases Laravel gives, then those of the project, the last alias() call replacing the one before', function (): void {
    $names = middlewareNamesIn([
        'vendor/laravel/framework/src/Illuminate/Foundation/Configuration/Middleware.php' => FRAMEWORK_MIDDLEWARE,
        'bootstrap/app.php' => <<<'PHP'
            <?php

            use App\Http\Middleware\CheckRole;
            use App\Http\Middleware\EnsureEmailIsVerified;
            use Illuminate\Foundation\Application;
            use Illuminate\Foundation\Configuration\Middleware;

            return Application::configure(basePath: dirname(__DIR__))
                ->withMiddleware(function (Middleware $middleware): void {
                    $middleware->alias(['old' => CheckRole::class]);
                    $middleware->alias([
                        'role' => CheckRole::class,
                        'verified' => EnsureEmailIsVerified::class,
                        'admin' => config('auth.admin'),
                    ]);
                })
                ->create();
            PHP,
    ]);

    expect($names->aliases)->toBe([
        'auth' => ['Illuminate\Auth\Middleware\Authenticate'],
        'can' => ['Illuminate\Auth\Middleware\Authorize'],
        'throttle' => ['Illuminate\Routing\Middleware\ThrottleRequestsWithRedis', 'Illuminate\Routing\Middleware\ThrottleRequests'],
        'verified' => ['App\Http\Middleware\EnsureEmailIsVerified'],
        'subscribed' => ['Spark\Http\Middleware\VerifyBillableIsSubscribed'],
        'role' => ['App\Http\Middleware\CheckRole'],
    ])
        ->and($names->knowsFramework)->toBeTrue()
        ->and(array_map(strval(...), $names->unread))->toBe(['bootstrap/app.php:14']);
});

it('reads the aliases of an HTTP kernel of the project, those of $middlewareAliases over those of $routeMiddleware', function (): void {
    $names = middlewareNamesIn([
        'app/Http/Kernel.php' => <<<'PHP'
            <?php

            namespace App\Http;

            use Illuminate\Foundation\Http\Kernel as HttpKernel;

            class Kernel extends HttpKernel
            {
                protected $routeMiddleware = [
                    'auth' => \App\Http\Middleware\OldAuthenticate::class,
                    'guest' => \App\Http\Middleware\RedirectIfAuthenticated::class,
                ];

                protected $middlewareAliases = [
                    'auth' => \App\Http\Middleware\Authenticate::class,
                    'admin' => 'App\Http\Middleware\EnsureAdmin',
                ];
            }
            PHP,
    ]);

    expect($names->aliases)->toBe([
        'auth' => ['App\Http\Middleware\Authenticate'],
        'guest' => ['App\Http\Middleware\RedirectIfAuthenticated'],
        'admin' => ['App\Http\Middleware\EnsureAdmin'],
    ])
        ->and($names->knowsFramework)->toBeFalse()
        ->and($names->unread)->toBe([]);
});

it('notes aliases it cannot read and knows no framework the project did not install', function (): void {
    $names = middlewareNamesIn(['bootstrap/app.php' => "<?php\n\n\$aliases = require 'aliases.php';\n\$middleware->alias(\$aliases);\n"]);

    expect($names->aliases)->toBe([])
        ->and($names->knowsFramework)->toBeFalse()
        ->and($names->unread)->toEqual([new SourceLocation('bootstrap/app.php', 4)]);
});

it('gives the names a middleware goes by: as the route gives it, then as each alias of its class', function (string $middleware, array $names): void {
    $aliases = new MiddlewareNames([
        'auth' => ['Illuminate\Auth\Middleware\Authenticate'],
        'login' => ['illuminate\auth\middleware\authenticate'],
        'throttle' => ['Illuminate\Routing\Middleware\ThrottleRequestsWithRedis', 'Illuminate\Routing\Middleware\ThrottleRequests'],
    ]);

    expect($aliases->of($middleware))->toBe($names);
})->with([
    'a class with parameters' => ['Illuminate\Auth\Middleware\Authenticate:sanctum', ['Illuminate\Auth\Middleware\Authenticate:sanctum', 'auth:sanctum', 'login:sanctum']],
    'a class without' => ['Illuminate\Routing\Middleware\ThrottleRequests', ['Illuminate\Routing\Middleware\ThrottleRequests', 'throttle']],
    'a class with a leading backslash' => ['\Illuminate\Auth\Middleware\Authenticate', ['\Illuminate\Auth\Middleware\Authenticate', 'auth', 'login']],
    'an alias the router did not resolve' => ['auth:web', ['auth:web']],
    'a group' => ['api', ['api']],
]);
