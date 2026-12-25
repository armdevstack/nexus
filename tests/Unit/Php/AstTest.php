<?php

declare(strict_types=1);

use Nexus\Php\Ast;
use Nexus\Php\PhpFileParser;
use PhpParser\Node\Param;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeFinder;
use PhpParser\PrettyPrinter\Standard;

function parameter(string $declaration): Param
{
    $statements = new PhpFileParser()->parseCode("<?php\n\nnamespace App;\n\nuse Carbon\\Carbon;\n\nfunction read({$declaration}) {}\n");
    $param = new NodeFinder()->findFirstInstanceOf($statements, Param::class);

    if (! $param instanceof Param) {
        throw new LogicException("No parameter in: {$declaration}");
    }

    return $param;
}

it('knows whether PHP lets a parameter receive null', function (string $declaration, bool $expected): void {
    expect(Ast::allowsNull(parameter($declaration)))->toBe($expected);
})->with([
    'no type' => ['$value', true],
    'a builtin type' => ['string $value', false],
    'a class' => ['Carbon $value', false],
    'a nullable type' => ['?string $value', true],
    'a union with null' => ['int|NULL $value', true],
    'mixed' => ['mixed $value', true],
    'a default of null, which makes the type nullable' => ['string $value = null', true],
    'a default other than null' => ['string $value = \'\'', false],
    'a union without null' => ['int|float $value', false],
    'an intersection or null' => ['(Countable&Traversable)|null $value', true],
    'an intersection' => ['Countable&Traversable $value', false],
]);

it('writes a type the way the source would with its classes imported', function (string $declaration, string $expected): void {
    $type = parameter($declaration)->type;

    expect($type === null ? null : Ast::typeText($type))->toBe($expected);
})->with([
    'a builtin type' => ['string $value', 'string'],
    'an imported class' => ['Carbon $value', 'Carbon'],
    'a fully qualified class' => ['\Illuminate\Support\Carbon $value', 'Carbon'],
    'a nullable type' => ['?int $value', '?int'],
    'a union' => ['int|float|null $value', 'int|float|null'],
    'a disjunctive normal form type' => ['(Countable&Traversable)|null $value', '(Countable&Traversable)|null'],
]);

it('finds the return statements of a function itself, not of the closures and classes inside it', function (): void {
    $statements = new PhpFileParser()->parseCode(<<<'PHP'
        <?php

        function casts(bool $short): array
        {
            $upper = static function (string $value): string {
                return strtoupper($value);
            };
            $lower = static fn(string $value): string => strtolower($value);
            $reader = new class {
                public function read(): int
                {
                    return 1;
                }
            };

            if ($short) {
                return [];
            }

            return ['views' => 'integer'];
        }
        PHP);
    $function = new NodeFinder()->findFirstInstanceOf($statements, Function_::class);

    expect($function)->not->toBeNull()
        ->and(array_map(static fn(Return_ $return): int => $return->getStartLine(), Ast::ownReturns($function)))->toBe([17, 20]);
});

it('gives what a function returns only when its one return ends it', function (string $body, ?string $expected): void {
    $statements = new PhpFileParser()->parseCode("<?php\n\nfunction defaults(bool \$short): array\n{\n{$body}\n}");
    $function = new NodeFinder()->findFirstInstanceOf($statements, Function_::class);
    $returned = $function === null ? null : Ast::returnedAtEnd($function);

    expect($returned === null ? null : new Standard()->prettyPrintExpr($returned))->toBe($expected);
})->with([
    'one return at the end' => ["    \$closure = fn() => [];\n\n    return ['votes' => 0];", "['votes' => 0]"],
    'an earlier return' => ["    if (\$short) {\n        return [];\n    }\n\n    return ['votes' => 0];", null],
    'no return at the end' => ["    if (\$short) {\n        return [];\n    }", null],
    'no statements' => ['', null],
]);

it('reads a property through a constant of the class itself, and tells the lists it cannot read', function (): void {
    $code = <<<'PHP'
        <?php

        namespace App\Providers;

        class EventServiceProvider
        {
            private const LISTEN = ['App\Events\OrderShipped' => []];

            protected $listen = self::LISTEN;

            protected $subscribe = \App\Modules\Registry::SUBSCRIBE;

            protected $bindings = static::MISSING;

            protected $singletons = null;

            protected $observers = [];
        }
        PHP;
    $class = new NodeFinder()->findFirstInstanceOf(new PhpFileParser()->parseCode($code), Class_::class);

    if (! $class instanceof Class_) {
        throw new LogicException('No class in the code');
    }

    expect(new Standard()->prettyPrintExpr(Ast::propertyValue($class, 'listen') ?? throw new LogicException('No value')))->toBe("['App\\Events\\OrderShipped' => []]")
        ->and(Ast::propertyValue($class, 'missing'))->toBeNull()
        ->and(Ast::unreadArrays($class, ['listen', 'subscribe', 'bindings', 'singletons', 'observers', 'missing']))->toBe(['subscribe' => 11, 'bindings' => 13]);
});

it('reads the classes a function returns objects or names of', function (string $body, array $expected): void {
    $statements = new PhpFileParser()->parseCode("<?php\n\nnamespace App\\Jobs;\n\nuse App\\Jobs\\Middleware\\RateLimited;\n\nfunction middleware(bool \$short)\n{\n{$body}\n}");
    $function = new NodeFinder()->findFirstInstanceOf($statements, Function_::class);

    expect($function === null ? [] : Ast::returnedClasses($function))->toBe($expected);
})->with([
    'a list of objects, one configured' => ["    return [new RateLimited(), (new Middleware\\Audited())->tag('jobs')];", ['App\Jobs\Middleware\RateLimited', 'App\Jobs\Middleware\Audited']],
    'names of classes' => ["    return [RateLimited::class, 'mail'];", ['App\Jobs\Middleware\RateLimited']],
    'a choice' => ['    return $short ? new RateLimited() : match (true) { default => new Middleware\\Audited() };', ['App\Jobs\Middleware\RateLimited', 'App\Jobs\Middleware\Audited']],
    'each return, not those of a closure' => ["    \$skip = fn() => new Middleware\\Unused();\n\n    if (\$short) {\n        return [];\n    }\n\n    return [new RateLimited()];", ['App\Jobs\Middleware\RateLimited']],
    'an object built elsewhere' => ['    return $this->middleware;', []],
]);

it('tells a value that is never an object', function (string $expression, bool $expected): void {
    $statements = new PhpFileParser()->parseCode("<?php\n\n{$expression};\n");
    $statement = $statements[0] ?? null;

    if (! $statement instanceof Expression) {
        throw new LogicException("No expression in: {$expression}");
    }

    expect(Ast::isPlainValue($statement->expr))->toBe($expected);
})->with([
    'a string' => ["'/var/storage'", true],
    'a joined string' => ["\$path . '/lang'", true],
    'a negative number' => ['-100', true],
    'an array' => ['[0.2, 0.1]', true],
    'a boolean' => ['true', true],
    'a negation' => ['! $enabled', true],
    'a cast to a string' => ['(string) $path', true],
    'a new object' => ['new Ledger()', false],
    'a cast to an object' => ['(object) $rates', false],
    'a fallback' => ['$ledger ?? $fallback', false],
    'a variable' => ['$ledger', false],
    'a call' => ['app(Ledger::class)', false],
]);
