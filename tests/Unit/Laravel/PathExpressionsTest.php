<?php

declare(strict_types=1);

use Nexus\Php\PhpFileParser;
use PhpParser\Node\Stmt\Expression;

it('reads a path the code writes as Laravel resolves it', function (string $path, ?string $expected): void {
    $statement = new PhpFileParser()->parseCode("<?php\n\n{$path};\n")[0];

    expect($statement)->toBeInstanceOf(Expression::class)
        ->and(services()->pathExpressions()->relative($statement instanceof Expression ? $statement->expr : null, 'bootstrap/app.php'))->toBe($expected);
})->with([
    'a string' => ["'app/Listeners'", 'app/Listeners'],
    'the directory of the file' => ["__DIR__ . '/../app/Listeners'", 'app/Listeners'],
    'the root through the directory of the file' => ["__DIR__ . '/..'", ''],
    'the application helper' => ["app_path('Listeners')", 'app/Listeners'],
    'the application helper alone' => ['app_path()', 'app'],
    'the resources helper' => ["resource_path('views/ui')", 'resources/views/ui'],
    'the root helper' => ["base_path('src/Listeners')", 'src/Listeners'],
    'the application of a provider' => ["\$this->app->path('Listeners')", 'app/Listeners'],
    'the application of the helper' => ["app()->basePath('modules/Billing/Listeners')", 'modules/Billing/Listeners'],
    'the application as the container' => ["\\Illuminate\\Container\\Container::getInstance()->path('Listeners')", 'app/Listeners'],
    'a method of another object' => ["\$this->files->path('Listeners')", null],
    'a path outside the root' => ["__DIR__ . '/../../shared'", null],
    'an absolute path' => ["'/var/www/app/Listeners'", null],
    'a path built at runtime' => ['app_path($directory)', null],
    'a constant' => ['LISTENERS_PATH', null],
]);
