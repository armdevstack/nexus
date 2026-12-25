<?php

declare(strict_types=1);

namespace Nexus\Php;

use Override;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\PostDec;
use PhpParser\Node\Expr\PostInc;
use PhpParser\Node\Expr\PreDec;
use PhpParser\Node\Expr\PreInc;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Global_;
use PhpParser\Node\Stmt\Static_;
use PhpParser\NodeVisitor;
use PhpParser\NodeVisitorAbstract;

/**
 * Collects, in one traversal, the writes to the variables of one scope: the code of the scope
 * itself, leaving out the functions and classes declared inside it, which have scopes of their
 * own. A closure inside it counts only for the variables it takes by reference.
 */
final class ScopeWrites extends NodeVisitorAbstract
{
    /**
     * Functions that may set any variable of the scope.
     */
    private const array ANY_VARIABLE = ['extract', 'parse_str'];

    /**
     * @var array<string, list<Expr|null>>
     */
    private array $values = [];

    private bool $opaque = false;

    /**
     * Records what the node writes, and does not enter a function or a class declared in the
     * scope.
     */
    #[Override]
    public function enterNode(Node $node): ?int
    {
        foreach ($this->written($node) as [$variable, $value]) {
            $this->values[$variable][] = $value;
        }

        $this->opaque = $this->opaque || $this->setsAnyVariable($node);

        return $node instanceof FunctionLike || $node instanceof ClassLike ? NodeVisitor::DONT_TRAVERSE_CHILDREN : null;
    }

    /**
     * @return array<string, list<Expr|null>> variable => each value written to it, in source
     *                                        order; null for one not spelled out
     */
    public function values(): array
    {
        return $this->values;
    }

    /**
     * Whether the scope may set any variable, so that none of its values can be trusted.
     */
    public function isOpaque(): bool
    {
        return $this->opaque;
    }

    /**
     * @return list<array{string, Expr|null}> each variable the node writes, with the value it
     *                                        gives it, null when that is not spelled out; a
     *                                        closure that takes a variable by reference may
     *                                        change it
     */
    private function written(Node $node): array
    {
        if ($node instanceof Closure) {
            return array_values(array_filter(array_map(
                static fn(Node\ClosureUse $use): ?array => $use->byRef && is_string($use->var->name) ? [$use->var->name, null] : null,
                $node->uses,
            )));
        }

        if ($node instanceof Assign && $node->var instanceof Variable && is_string($node->var->name)) {
            return [[$node->var->name, $node->expr]];
        }

        $targets = match (true) {
            $node instanceof Assign, $node instanceof AssignOp => [$node->var],
            $node instanceof AssignRef => [$node->var, $node->expr],
            $node instanceof PreInc, $node instanceof PreDec, $node instanceof PostInc, $node instanceof PostDec => [$node->var],
            $node instanceof Foreach_ => [$node->keyVar, $node->valueVar, ...($node->byRef ? [$node->expr] : [])],
            $node instanceof Global_ => $node->vars,
            $node instanceof Static_ => array_map(static fn(Node\StaticVar $static): Expr => $static->var, $node->vars),
            default => [],
        };
        $written = [];

        foreach ($targets as $target) {
            foreach ($this->variables($target) as $variable) {
                $written[] = [$variable, null];
            }
        }

        return $written;
    }

    /**
     * @return list<string> the variables a write to the target changes: the variable itself,
     *                      the array an element belongs to, or each variable of a list()
     */
    private function variables(?Node $target): array
    {
        while ($target instanceof ArrayDimFetch) {
            $target = $target->var;
        }

        if ($target instanceof Variable) {
            return is_string($target->name) ? [$target->name] : [];
        }

        if ($target instanceof Expr\List_ || $target instanceof Expr\Array_) {
            return array_merge(...array_map(fn(?Node\ArrayItem $item): array => $this->variables($item?->value), $target->items));
        }

        return [];
    }

    /**
     * Whether the node may set any variable of the scope, as `extract()` or `$$name` do.
     */
    private function setsAnyVariable(Node $node): bool
    {
        return ($node instanceof Variable && ! is_string($node->name))
            || ($node instanceof FuncCall && $node->name instanceof Name && in_array($node->name->toLowerString(), self::ANY_VARIABLE, true));
    }
}
