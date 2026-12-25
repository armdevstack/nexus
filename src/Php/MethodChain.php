<?php

declare(strict_types=1);

namespace Nexus\Php;

use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;

/**
 * Method calls chained on one expression, such as `$table->string('name')->nullable()`: the
 * expression they start from, and the calls in the order they run.
 */
final readonly class MethodChain
{
    /**
     * @param non-empty-list<MethodCall> $calls innermost call first
     */
    private function __construct(
        public Expr $root,
        public array $calls,
    ) {}

    /**
     * Takes a chain of method calls apart, down to the expression it starts from.
     *
     * @return self|null null when the expression is not a method call
     */
    public static function of(Expr $expression): ?self
    {
        $calls = [];

        while ($expression instanceof MethodCall) {
            array_unshift($calls, $expression);
            $expression = $expression->var;
        }

        if ($calls === []) {
            return null;
        }

        return new self($expression, $calls);
    }

    /**
     * Whether the chain starts from the variable, named without `$`, such as the `$table` of a
     * Blueprint closure.
     */
    public function isRootedAt(string $variable): bool
    {
        return $this->root instanceof Variable && $this->root->name === $variable;
    }

    /**
     * The innermost call, made on the root itself: `string('name')` in
     * `$table->string('name')->nullable()`.
     */
    public function first(): MethodCall
    {
        return $this->calls[0];
    }

    /**
     * @return MethodCall|null the first call after the innermost one to the method, its name
     *                         written in the same case, such as the `nullable()` of a column
     *                         definition
     */
    public function find(string $method): ?MethodCall
    {
        return array_find(
            array_slice($this->calls, 1),
            static fn(MethodCall $call): bool => Ast::methodName($call) === $method,
        );
    }
}
