<?php

declare(strict_types=1);

use Nexus\Laravel\AnonymousComponentPath;
use Nexus\Laravel\AnonymousComponentPaths;
use Nexus\Php\PhpFileParser;

/**
 * @return list<string> each directory the code registers as "directory (prefix) at line",
 *                      read as if it were in app/Providers/BladeServiceProvider.php
 */
function anonymousComponentPathsIn(string $code): array
{
    return array_map(
        static fn(AnonymousComponentPath $path): string => ($path->directory ?? 'unread') . ' (' . ($path->prefix ?? 'no prefix') . ") at {$path->location}",
        new AnonymousComponentPaths(services()->pathExpressions())->in(new PhpFileParser()->parseCode("<?php\n\nnamespace App\\Providers;\n\nuse Illuminate\\Support\\Facades\\Blade;\n\n{$code}"), 'app/Providers/BladeServiceProvider.php'),
    );
}

it('reads the directory a registration names relative to the root, as each way of writing it resolves', function (string $call, string $expected): void {
    expect(anonymousComponentPathsIn("Blade::anonymousComponentPath({$call});"))->toBe(["{$expected} (no prefix) at app/Providers/BladeServiceProvider.php:7"]);
})->with([
    'from the directory of the file' => ["__DIR__ . '/../../resources/views/blade'", 'resources/views/blade'],
    'from the views' => ["resource_path('views/ui')", 'resources/views/ui'],
    'from the root' => ["base_path('resources/views/ui/')", 'resources/views/ui'],
    'from the app directory' => ["app_path('../resources/views/ui')", 'resources/views/ui'],
    'with a step that stays' => ["resource_path('./views/./ui')", 'resources/views/ui'],
    'written relative to the root' => ["'resources/views/ui'", 'resources/views/ui'],
]);

it('keeps a prefix and marks a directory it cannot resolve within the root', function (): void {
    expect(anonymousComponentPathsIn(<<<'PHP'
        Blade::anonymousComponentPath(resource_path('views/dashboard'), 'dashboard');
        \Blade::anonymousComponentPath(prefix: 'admin', path: resource_path('views/admin'));
        Blade::anonymousComponentPath($this->path);
        Blade::anonymousComponentPath('/var/www/views');
        Blade::anonymousComponentPath(__DIR__ . '/../../../views');
        Blade::anonymousComponentPath(storage_path('views'));
        Blade::component('alert', Alert::class);
        View::anonymousComponentPath(resource_path('views/other'));
        $this->app['blade.compiler']->anonymousComponentPath(resource_path('views/shop'), 'shop');
        $blade->anonymousComponentPath(resource_path('views/mail'));
        PHP))->toBe([
        'resources/views/dashboard (dashboard) at app/Providers/BladeServiceProvider.php:7',
        'resources/views/admin (admin) at app/Providers/BladeServiceProvider.php:8',
        'unread (no prefix) at app/Providers/BladeServiceProvider.php:9',
        'unread (no prefix) at app/Providers/BladeServiceProvider.php:10',
        'unread (no prefix) at app/Providers/BladeServiceProvider.php:11',
        'unread (no prefix) at app/Providers/BladeServiceProvider.php:12',
        'resources/views/shop (shop) at app/Providers/BladeServiceProvider.php:15',
        'resources/views/mail (no prefix) at app/Providers/BladeServiceProvider.php:16',
    ]);
});

it('tells source code that spells the registration, to be worth parsing', function (string $source, bool $expected): void {
    expect(new AnonymousComponentPaths(services()->pathExpressions())->mentionedIn($source))->toBe($expected);
})->with([
    'the facade' => ['Blade::anonymousComponentPath($path);', true],
    'in another case' => ['$blade->AnonymousComponentPath($path);', true],
    'none' => ['Blade::component("alert", Alert::class);', false],
]);
