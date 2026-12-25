<?php

declare(strict_types=1);

use Nexus\Diagnostics\Diagnostics;
use Nexus\Graph\SourceLocation;

/**
 * @param array<string, string> $files path => source
 *
 * @return list<string> the directories, then the places Nexus cannot read as `? file:line`,
 *                      then those that set how to guess class names as `guess file:line`
 */
function discoveryIn(array $files): array
{
    $root = temporaryProject($files);

    try {
        $project = services()->projectLoader()->load($root);
        $read = services()->eventDiscoveryPaths()->read(services()->classIndexer()->index($project, new Diagnostics()->scope('classes')), $project);

        return [
            ...$read->directories,
            ...array_map(static fn(SourceLocation $location): string => "? {$location}", $read->unread),
            ...array_map(static fn(SourceLocation $location): string => "guess {$location}", $read->guessers),
        ];
    } finally {
        removeDirectory($root);
    }
}

/**
 * @return string an application built the way Laravel 11 and later build it, with the calls given
 */
function bootstrapApp(string $calls = ''): string
{
    return "<?php\n\nuse Illuminate\\Foundation\\Application;\n\nreturn Application::configure(basePath: dirname(__DIR__))\n    ->withRouting(web: __DIR__ . '/../routes/web.php'){$calls}\n    ->create();\n";
}

/**
 * @return string a provider that extends the framework's event service provider, with the body given
 */
function eventProvider(string $body): string
{
    return "<?php\n\nnamespace App\\Providers;\n\nuse Illuminate\\Foundation\\Support\\Providers\\EventServiceProvider as ServiceProvider;\n\nclass EventServiceProvider extends ServiceProvider\n{\n{$body}\n}\n";
}

it('tells where Laravel discovers the listeners of an application', function (array $files, array $expected): void {
    expect(discoveryIn($files))->toBe($expected);
})->with([
    'an application built by configure()' => [['bootstrap/app.php' => bootstrapApp()], ['app/Listeners']],
    'discovery left on' => [['bootstrap/app.php' => bootstrapApp("\n    ->withEvents()")], ['app/Listeners']],
    'directories of its own' => [['bootstrap/app.php' => bootstrapApp("\n    ->withEvents(discover: [\n        __DIR__ . '/../app/Listeners',\n        app_path('Domain/*/Listeners'),\n        \$modules,\n    ])")], ['app/Listeners', 'app/Domain/*/Listeners', '? bootstrap/app.php:10']],
    'an empty list of directories' => [['bootstrap/app.php' => bootstrapApp("\n    ->withEvents(discover: [])")], ['app/Listeners']],
    'discovery turned off' => [['bootstrap/app.php' => bootstrapApp("\n    ->withEvents(false)")], []],
    'directories Nexus cannot read' => [['bootstrap/app.php' => bootstrapApp("\n    ->withEvents(\$directories)")], ['? bootstrap/app.php:7']],
    'an application built before Laravel 11' => [['bootstrap/app.php' => "<?php\n\n\$app = new Illuminate\\Foundation\\Application(dirname(__DIR__));\n\nreturn \$app;\n"], []],
    'no bootstrap file' => [[], []],
    'a bootstrap file Nexus cannot parse' => [['bootstrap/app.php' => "<?php\n\nreturn Application::configure(\n    ->create();\n"], ['? bootstrap/app.php:4']],
    'a bootstrap file that sets how to guess class names' => [['bootstrap/app.php' => "<?php\n\nIlluminate\\Foundation\\Events\\DiscoverEvents::guessClassNamesUsing(fn(\$file) => 'App\\\\Listeners\\\\' . \$file->getBasename('.php'));\n\nreturn Illuminate\\Foundation\\Application::configure(basePath: dirname(__DIR__))->create();\n"], ['app/Listeners', 'guess bootstrap/app.php:3']],
    'a service provider that sets it through a trait' => [[
        'app/Providers/AppServiceProvider.php' => classFile('App\Providers', "class AppServiceProvider extends \\Illuminate\\Support\\ServiceProvider\n{\n    use GuessesListeners;\n}"),
        'app/Providers/GuessesListeners.php' => classFile('App\Providers', "trait GuessesListeners\n{\n    public function boot(): void\n    {\n        \\Illuminate\\Foundation\\Events\\DiscoverEvents::guessClassNamesUsing(fn(\$file) => \$file->getBasename('.php'));\n    }\n}"),
    ], ['guess app/Providers/GuessesListeners.php:9']],
    'a provider that discovers' => [['app/Providers/EventServiceProvider.php' => eventProvider("    public function shouldDiscoverEvents(): bool\n    {\n        return true;\n    }")], ['app/Listeners']],
    'a provider that discovers in its own directories' => [['app/Providers/EventServiceProvider.php' => eventProvider("    public function shouldDiscoverEvents(): bool\n    {\n        return true;\n    }\n\n    protected function discoverEventsWithin(): array\n    {\n        return [\$this->app->path('Billing/Listeners'), base_path('modules/Listeners')];\n    }")], ['app/Billing/Listeners', 'modules/Listeners']],
    'a provider that does not discover' => [['app/Providers/EventServiceProvider.php' => eventProvider('    protected $listen = [];')], []],
    'a provider that may discover' => [['app/Providers/EventServiceProvider.php' => eventProvider("    public function shouldDiscoverEvents(): bool\n    {\n        return config('events.discover');\n    }")], ['? app/Providers/EventServiceProvider.php:9']],
    'both, in one place' => [['bootstrap/app.php' => bootstrapApp(), 'app/Providers/EventServiceProvider.php' => eventProvider("    public function shouldDiscoverEvents(): bool\n    {\n        return true;\n    }")], ['app/Listeners']],
]);
