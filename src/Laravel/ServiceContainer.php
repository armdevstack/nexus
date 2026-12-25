<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\Ast;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;

/**
 * How code reaches Laravel's service container: `app()` with no name, a service provider's
 * `$this->app`, `Container::getInstance()`, and the `App` facade; and how it asks the
 * container for an object: `make()`, `makeWith()`, `get()`, or as an array.
 */
final readonly class ServiceContainer
{
    /**
     * The `App` facade, by the names it is written with once resolved, lowercase.
     */
    private const array FACADES = ['illuminate\support\facades\app', 'app'];

    /**
     * The classes whose `getInstance()` gives the container, lowercase.
     */
    private const array CONTAINERS = ['illuminate\container\container', 'illuminate\foundation\application'];

    /**
     * The methods of the container that resolve the name they are given => the name of its
     * parameter.
     */
    private const array RESOLVING_METHODS = ['make' => 'abstract', 'makewith' => 'abstract', 'get' => 'id'];

    /**
     * Whether the call is made on the container: through an expression that gives it, or
     * through the `App` facade.
     *
     * @param list<string> $variables variables known to hold the container, such as the
     *                                `$app` a binding's closure is given
     */
    public function isCalled(MethodCall|StaticCall $call, array $variables = []): bool
    {
        return $call instanceof StaticCall
            ? $call->class instanceof Name && in_array($call->class->toLowerString(), self::FACADES, true)
            : $this->gives($call->var, $variables);
    }

    /**
     * @return Expr|null the name a call on the container resolves, as `make()`, `makeWith()` and
     *                   `get()` are given it; null for any other method
     */
    public function resolvedName(MethodCall|StaticCall $call): ?Expr
    {
        $parameter = self::RESOLVING_METHODS[strtolower(Ast::methodName($call) ?? '')] ?? null;

        return $parameter === null ? null : Ast::argument($call, 0, $parameter);
    }

    /**
     * @param list<string> $variables variables known to hold the container
     *
     * @return Expr|null the name the container is asked for as an array, as in
     *                   `$this->app['billing']`, which `offsetGet()` makes; null when the array
     *                   is not the container
     */
    public function indexedName(ArrayDimFetch $fetch, array $variables = []): ?Expr
    {
        return $this->gives($fetch->var, $variables) ? $fetch->dim : null;
    }

    /**
     * Whether the expression gives the container, which is the application: `app()` with no
     * name, a service provider's `$this->app`, `Container::getInstance()`, or a variable known
     * to hold it.
     *
     * @param list<string> $variables variables known to hold the container
     */
    public function gives(Expr $expression, array $variables = []): bool
    {
        return match (true) {
            $expression instanceof FuncCall => $expression->name instanceof Name && $expression->name->toLowerString() === 'app' && $expression->args === [],
            $expression instanceof PropertyFetch => $this->isVariable($expression->var, ['this']) && $expression->name instanceof Identifier && $expression->name->toString() === 'app',
            $expression instanceof StaticCall => $expression->class instanceof Name && in_array($expression->class->toLowerString(), self::CONTAINERS, true) && strtolower(Ast::methodName($expression) ?? '') === 'getinstance',
            default => $this->isVariable($expression, $variables),
        };
    }

    /**
     * @param list<string> $names
     */
    private function isVariable(Expr $expression, array $names): bool
    {
        return $expression instanceof Variable && is_string($expression->name) && in_array($expression->name, $names, true);
    }
}
