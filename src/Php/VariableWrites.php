<?php

declare(strict_types=1);

namespace Nexus\Php;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ClosureUse;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\List_;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PostDec;
use PhpParser\Node\Expr\PostInc;
use PhpParser\Node\Expr\PreDec;
use PhpParser\Node\Expr\PreInc;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name;
use PhpParser\Node\StaticVar;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Global_;
use PhpParser\Node\Stmt\Static_;
use PhpParser\Node\Stmt\Unset_;
use PhpParser\NodeFinder;
use ReflectionFunction;
use ReflectionParameter;

/**
 * The variables code may change, read from the source: assignments, including to an element
 * or a property, `++` and `--`, `unset()`, foreach variables, references, `global`, `static`,
 * and the arguments a PHP function takes by reference, such as `array_push($columns, ...)`.
 * A function of the project is taken to receive its arguments by value.
 */
final readonly class VariableWrites
{
    /**
     * Functions that may set any variable of the scope.
     */
    private const array ANY_VARIABLE = ['extract'];

    /**
     * @param array<Node> $code
     *
     * @return list<string>|null the names of the variables; null when any variable may change
     */
    public function in(array $code): ?array
    {
        $written = $this->written($code);

        return $written === null ? null : array_values(array_unique(array_merge(...array_column($written, 1))));
    }

    /**
     * @param array<Node> $code
     *
     * @return list<Node>|null the nodes that may write to the variable, in source order; null
     *                         when one may write to any variable
     */
    public function writing(array $code, string $variable): ?array
    {
        $written = $this->written($code);

        return $written === null ? null : array_column(array_values(array_filter($written, static fn(array $write): bool => in_array($variable, $write[1], true))), 0);
    }

    /**
     * @param array<Node> $code
     *
     * @return list<array{Node, list<string>}>|null each node that may write, in source order,
     *                                             with the variables it writes; null when one
     *                                             may write to any variable
     */
    private function written(array $code): ?array
    {
        $written = [];

        foreach (new NodeFinder()->find($code, $this->mayWrite(...)) as $node) {
            $variables = $this->writtenBy($node);

            if ($variables === null) {
                return null;
            }

            $written[] = [$node, $variables];
        }

        return $written;
    }

    private function mayWrite(Node $node): bool
    {
        return $node instanceof Assign || $node instanceof AssignOp || $node instanceof AssignRef
            || $node instanceof PreInc || $node instanceof PreDec || $node instanceof PostInc || $node instanceof PostDec
            || $node instanceof Unset_ || $node instanceof Foreach_ || $node instanceof Global_ || $node instanceof Static_
            || $node instanceof Closure || $node instanceof FuncCall;
    }

    /**
     * @return list<string>|null the variables the node may write; null when it may write any
     */
    private function writtenBy(Node $node): ?array
    {
        $targets = $this->targets($node);

        if ($targets === null) {
            return null;
        }

        $variables = array_map($this->variables(...), $targets);

        return in_array(null, $variables, true) ? null : array_merge(...$variables);
    }

    /**
     * @return list<Expr|null>|null the expressions the node writes to; null when it may write
     *                              to any variable
     */
    private function targets(Node $node): ?array
    {
        return match (true) {
            $node instanceof Assign, $node instanceof AssignOp => [$node->var],
            $node instanceof AssignRef => [$node->var, $node->expr],
            $node instanceof PreInc, $node instanceof PreDec, $node instanceof PostInc, $node instanceof PostDec => [$node->var],
            $node instanceof Unset_, $node instanceof Global_ => array_values($node->vars),
            $node instanceof Static_ => array_values(array_map(static fn(StaticVar $static): Expr => $static->var, $node->vars)),
            $node instanceof Foreach_ => [$node->keyVar, $node->valueVar, ...($node->byRef ? [$node->expr] : [])],
            $node instanceof Closure => array_values(array_map(
                static fn(ClosureUse $use): Expr => $use->var,
                array_filter($node->uses, static fn(ClosureUse $use): bool => $use->byRef),
            )),
            $node instanceof FuncCall => $this->byReference($node),
            default => [],
        };
    }

    /**
     * @return list<Expr>|null the arguments a PHP function takes by reference
     */
    private function byReference(FuncCall $call): ?array
    {
        $name = $call->name instanceof Name ? strtolower(ltrim($call->name->toString(), '\\')) : null;

        if ($name !== null && in_array($name, self::ANY_VARIABLE, true)) {
            return null;
        }

        $function = $name !== null && function_exists($name) ? new ReflectionFunction($name) : null;

        if ($function === null || ! $function->isInternal()) {
            return [];
        }

        $parameters = $function->getParameters();
        $written = [];

        foreach ($call->getRawArgs() as $position => $argument) {
            if ($argument instanceof Arg && $this->parameter($parameters, $position, $argument)?->isPassedByReference() === true) {
                $written[] = $argument->value;
            }
        }

        return $written;
    }

    /**
     * @param list<ReflectionParameter> $parameters
     */
    private function parameter(array $parameters, int $position, Arg $argument): ?ReflectionParameter
    {
        $name = $argument->name?->toString();

        if ($name !== null) {
            return array_find($parameters, static fn(ReflectionParameter $parameter): bool => $parameter->name === $name);
        }

        $last = $parameters === [] ? null : $parameters[count($parameters) - 1];

        return $parameters[$position] ?? ($last?->isVariadic() === true ? $last : null);
    }

    /**
     * @return list<string>|null the variables that hold what the expression names; null when
     *                           one has a computed name, `$$name`, which may be any
     */
    private function variables(?Expr $target): ?array
    {
        if ($target instanceof Variable) {
            return match (true) {
                ! is_string($target->name) => null,
                $target->name === 'this' => [],
                default => [$target->name],
            };
        }

        if ($target instanceof ArrayDimFetch || $target instanceof PropertyFetch || $target instanceof NullsafePropertyFetch) {
            return $this->variables($target->var);
        }

        if (! $target instanceof List_ && ! $target instanceof Array_) {
            return [];
        }

        $names = [];

        foreach ($target->items as $item) {
            $inner = $this->variables($item?->value);

            if ($inner === null) {
                return null;
            }

            array_push($names, ...$inner);
        }

        return $names;
    }
}
