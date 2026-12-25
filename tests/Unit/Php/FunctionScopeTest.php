<?php

declare(strict_types=1);

use Nexus\Php\FunctionScope;
use Nexus\Php\PhpFileParser;
use Nexus\Php\ScopedNodeFinder;
use PhpParser\Node;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name;
use PhpParser\PrettyPrinter\Standard;

/**
 * The scope in which the code calls `subject()`.
 */
function scopeOfSubject(string $code): FunctionScope
{
    $found = ScopedNodeFinder::find(
        new PhpFileParser()->parseCode("<?php\n\n{$code}\n"),
        static fn(Node $node): bool => $node instanceof FuncCall && $node->name instanceof Name && $node->name->toString() === 'subject',
    );

    return ($found[0] ?? throw new LogicException('The code does not call subject().'))->scope;
}

/**
 * @return array<string, list<string>> variable => each value written to it, printed, `?` for
 *                                     one not spelled out
 */
function describeValues(?FunctionScope $scope): array
{
    return array_map(
        static fn(array $values): array => array_map(static fn(?Node\Expr $value): string => $value === null ? '?' : new Standard()->prettyPrintExpr($value), $values),
        $scope->values ?? [],
    );
}

it('reads the parameters and the values of a function', function (): void {
    $scope = scopeOfSubject(<<<'PHP'
        function show(\App\Models\Post $post, int|string $id, $untyped)
        {
            $query = Post::query();
            $query = $query->where('id', $id);
            $post->title = 'Read';
            subject();
        }
        PHP);

    expect($scope->parameters)->toBe(['post' => ['App\Models\Post'], 'id' => [], 'untyped' => []])
        ->and(describeValues($scope))->toBe(['query' => ['\\Post::query()', '$query->where(\'id\', $id)']]);
});

it('takes a value it cannot read for a write it does not follow', function (string $write, string $variable): void {
    expect(describeValues(scopeOfSubject("function show()\n{\n    {$write};\n    subject();\n}"))[$variable] ?? null)->toBe(['?']);
})->with([
    'a compound assignment' => ['$posts .= "x"', 'posts'],
    'an element of an array' => ['$posts[] = $post', 'posts'],
    'a nested element' => ['$posts["a"]["b"] = $post', 'posts'],
    'list()' => ['[$first, $posts] = $pair', 'posts'],
    'the element of a foreach' => ['foreach ($pages as $posts) {}', 'posts'],
    'the key of a foreach' => ['foreach ($pages as $posts => $page) {}', 'posts'],
    'a reference' => ['$posts = &$other', 'posts'],
    'the variable a reference points at' => ['$other = &$posts', 'posts'],
    'an increment' => ['$posts++', 'posts'],
    'a static variable' => ['static $posts = null', 'posts'],
    'a global variable' => ['global $posts', 'posts'],
    'a closure that takes it by reference' => ['$load = function () use (&$posts) {}', 'posts'],
]);

it('leaves out what the functions and classes inside it write', function (): void {
    $scope = scopeOfSubject(<<<'PHP'
        function show()
        {
            $load = function () { $inner = 1; };
            $arrow = fn () => $other = 2;
            $class = new class { public function run() { $method = 3; } };
            subject();
        }
        PHP);

    expect(array_keys($scope->values))->toBe(['load', 'arrow', 'class']);
});

it('finds the scope that gives a variable its value', function (string $code, string $variable, ?string $owner): void {
    $scope = scopeOfSubject($code);
    $found = $scope->owner($variable);

    expect($found === null ? null : ($found === $scope ? 'own' : 'outer'))->toBe($owner);
})->with([
    'an assignment of the scope' => ["function show()\n{\n    \$post = 1;\n    subject();\n}", 'post', 'own'],
    'a parameter' => ["function show(\$post)\n{\n    subject();\n}", 'post', 'own'],
    'a variable a closure takes' => ["function show()\n{\n    \$post = 1;\n    \$load = function () use (\$post) { subject(); };\n}", 'post', 'outer'],
    'a variable a closure does not take' => ["function show()\n{\n    \$post = 1;\n    \$load = function () { subject(); };\n}", 'post', null],
    'a variable of an arrow function' => ["function show()\n{\n    \$post = 1;\n    \$load = fn () => subject();\n}", 'post', 'outer'],
    'a variable of the function around a method' => ["function show()\n{\n    \$post = 1;\n    \$class = new class { public function run() { subject(); } };\n}", 'post', null],
    'a variable of the top of a file' => ["\$post = 1;\nsubject();", 'post', 'own'],
    'a variable no one sets' => ["function show()\n{\n    subject();\n}", 'post', null],
    'code that may set any variable' => ["function show()\n{\n    \$post = 1;\n    extract(\$data);\n    subject();\n}", 'post', null],
    'a variable variable' => ["function show()\n{\n    \$post = 1;\n    \$\$name = 2;\n    subject();\n}", 'post', null],
]);
