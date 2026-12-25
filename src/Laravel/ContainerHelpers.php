<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\Ast;
use Nexus\Php\ContainerRequests;
use Override;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Name;

/**
 * The ways Laravel offers to ask its service container for an object: the `app()` and
 * `resolve()` helpers, `make()`, `makeWith()` and `get()` on the container or the `App`
 * facade, and the container read as an array (`app()['billing']`).
 */
final readonly class ContainerHelpers implements ContainerRequests
{
    /**
     * The helpers that resolve the name they are given => the name of its parameter.
     */
    private const array HELPERS = ['app' => 'abstract', 'resolve' => 'name'];

    /**
     * @param ServiceContainer $container tells a call made on the container
     */
    public function __construct(
        private ServiceContainer $container,
    ) {}

    /**
     * Reads the name a helper, the facade or the container is given, written as `Billing::class`
     * or as a string; a name built at runtime is not read.
     */
    #[Override]
    public function requested(Expr $expression): ?string
    {
        $name = match (true) {
            $expression instanceof FuncCall => $this->helperArgument($expression),
            $expression instanceof MethodCall, $expression instanceof StaticCall => $this->container->isCalled($expression) ? $this->container->resolvedName($expression) : null,
            $expression instanceof ArrayDimFetch => $this->container->indexedName($expression),
            default => null,
        };

        return Ast::className($name) ?? Ast::string($name);
    }

    private function helperArgument(FuncCall $call): ?Expr
    {
        $parameter = $call->name instanceof Name ? self::HELPERS[$call->name->toLowerString()] ?? null : null;

        return $parameter === null ? null : Ast::argument($call, 0, $parameter);
    }
}
