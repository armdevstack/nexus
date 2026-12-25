<?php

declare(strict_types=1);

use Nexus\Php\PhpFileParser;
use PhpParser\Node\Stmt\Expression;
use PhpParser\NodeFinder;

it('reads what an expression asks the service container for', function (string $expression, ?string $expected): void {
    $code = "<?php\n\nnamespace App\\Http\\Controllers;\n\nuse App\\Services\\Billing;\nuse Illuminate\\Foundation\\Application;\nuse Illuminate\\Support\\Facades\\App;\nuse Illuminate\\Support\\Facades\\Cache;\n\n{$expression};\n";
    $statement = new NodeFinder()->findFirstInstanceOf(new PhpFileParser()->parseCode($code), Expression::class);

    expect($statement)->toBeInstanceOf(Expression::class)
        ->and(services()->containerHelpers()->requested($statement->expr))->toBe($expected);
})->with([
    'the helper, by class' => ['app(Billing::class)', 'App\Services\Billing'],
    'the helper, by a name bound to a class' => ["app('billing', ['currency' => 'EUR'])", 'billing'],
    'the helper, by its parameter name' => ['app(abstract: Billing::class)', 'App\Services\Billing'],
    'resolve()' => ['resolve(name: Billing::class)', 'App\Services\Billing'],
    'the facade' => ['App::makeWith(Billing::class, [])', 'App\Services\Billing'],
    'the facade by its global alias' => ['\App::make(Billing::class)', 'App\Services\Billing'],
    'the container app() gives' => ["app()->get('billing')", 'billing'],
    'the container of the application' => ['Application::getInstance()->make(Billing::class)', 'App\Services\Billing'],
    'the container app() gives, as an array' => ['app()[Billing::class]', 'App\Services\Billing'],
    "a provider's container, as an array" => ["\$this->app['billing']", 'billing'],
    'another array' => ["\$this->config['billing']", null],
    'a name built at runtime' => ['app($name)', null],
    'the container itself' => ['app()', null],
    'another method of the container' => ['app()->bound(Billing::class)', null],
    'make() on another object' => ['$factory->make(Billing::class)', null],
    'another facade' => ["Cache::get('billing')", null],
]);
