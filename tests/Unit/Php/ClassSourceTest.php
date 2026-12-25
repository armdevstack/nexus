<?php

declare(strict_types=1);

use Nexus\Diagnostics\Diagnostics;
use PhpParser\Node\Param;

it('reads the syntax tree of a method a class or a trait declares', function (string $class, string $method, ?string $expected): void {
    $root = temporaryProject([
        'app/Invoice.php' => "<?php\n\nnamespace App;\n\nfinal class Invoice\n{\n    use Totals;\n\n    public function number(): string\n    {\n        return 'A-1';\n    }\n}\n",
        'app/Totals.php' => "<?php\n\nnamespace App;\n\ntrait Totals\n{\n    public function total(\\Brick\\Money \$money): int\n    {\n        return 0;\n    }\n}\n",
    ]);

    try {
        $project = services()->projectLoader()->load($root);
        $classes = services()->classIndexer()->index($project, new Diagnostics()->scope('classes'));
        $info = $classes->find($class) ?? $classes->trait($class);
        $node = $info === null ? null : services()->classSource()->method($project, $info, $method);

        expect($node === null ? null : "{$node->name}() on line {$node->getStartLine()}, " . implode(', ', array_map(
            static fn(Param $param): string => $param->type?->toString() ?? 'untyped',
            $node->params,
        )))->toBe($expected);
    } finally {
        removeDirectory($root);
    }
})->with([
    'a method of a class' => ['App\Invoice', 'number', 'number() on line 9, '],
    'a method of a trait, with its names resolved' => ['App\Totals', 'total', 'total() on line 7, Brick\Money'],
    'a method named in another case, as PHP allows' => ['App\Invoice', 'NUMBER', 'number() on line 9, '],
    'a method the class takes from a trait, which it does not declare itself' => ['App\Invoice', 'total', null],
]);

it('reads nothing from a file that no longer parses', function (): void {
    $root = temporaryProject(['app/Invoice.php' => "<?php\n\nnamespace App;\n\nfinal class Invoice\n{\n    public function number() {}\n}\n"]);

    try {
        $project = services()->projectLoader()->load($root);
        $invoice = services()->classIndexer()->index($project, new Diagnostics()->scope('classes'))->find('App\Invoice');
        file_put_contents("{$root}/app/Invoice.php", "<?php\n\nfinal class Invoice {\n");

        expect($invoice)->not->toBeNull()
            ->and(services()->classSource()->method($project, $invoice, 'number'))->toBeNull();
    } finally {
        removeDirectory($root);
    }
});

it('reads the namespace and imports where a class is declared', function (): void {
    $root = temporaryProject([
        'app/Http/Resources/PostResource.php' => "<?php\n\nnamespace App\\Http\\Resources;\n\nuse App\\Models\\Post;\n\nclass PostResource {}\n",
    ]);

    try {
        $project = services()->projectLoader()->load($root);
        $classes = services()->classIndexer()->index($project, new Diagnostics()->scope('classes'));
        $info = $classes->find('App\Http\Resources\PostResource');
        $scope = $info === null ? null : services()->classSource()->nameScope($project, $info);

        expect($scope?->resolve('Post'))->toBe('App\Models\Post')
            ->and($scope?->resolve('CommentResource'))->toBe('App\Http\Resources\CommentResource');
    } finally {
        removeDirectory($root);
    }
});
