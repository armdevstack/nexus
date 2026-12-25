<?php

declare(strict_types=1);

namespace Nexus\Php;

use PhpParser\Node;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeFinder;

/**
 * Reads how a function builds the arrays it returns, step by step, without running it: an
 * array it returns as written, `return [...]`, and one it builds in a variable first,
 * `$data = [...];` and then `$data['key'] = ...;`, where a statement inside a condition, a
 * loop or a `try` sets its element only maybe; and what the variables its steps read were
 * set to, where the function sets them once, ahead of them.
 */
final readonly class ReturnedArrays
{
    /**
     * @param VariableWrites $writes finds the code that may change the variable
     */
    public function __construct(
        private VariableWrites $writes,
    ) {}

    /**
     * @return list<BuiltArray> one for each return statement of the function itself, in
     *                          source order
     */
    public function of(FunctionLike $function): array
    {
        return array_map(fn(Return_ $return): BuiltArray => $this->returned($function, $return), Ast::ownReturns($function));
    }

    private function returned(FunctionLike $function, Return_ $return): BuiltArray
    {
        $value = $return->expr;

        return match (true) {
            $value instanceof Array_ => new BuiltArray(ArrayEntry::of($value), $return->getStartLine(), variables: $this->variables($function, $return)),
            $value instanceof Variable && is_string($value->name) => $this->built($function, $value->name, $return),
            default => new BuiltArray([], $return->getStartLine(), $return->getStartLine()),
        };
    }

    /**
     * @param Node $first the first step that builds the array: the return of an array as
     *                    written, else the statement that sets the variable first
     *
     * @return array<string, Expr> the variables a statement of the function's own body sets
     *                             ahead of the first step, which nothing else in the function
     *                             changes => the expression it sets, in source order
     */
    private function variables(FunctionLike $function, Node $first): array
    {
        $body = $function->getStmts() ?? [];
        $variables = [];

        foreach ($body as $statement) {
            $assign = $statement instanceof Expression ? $statement->expr : null;

            if (! $assign instanceof Assign || ! $assign->var instanceof Variable || ! is_string($assign->var->name)) {
                continue;
            }

            if (self::isBefore($assign, $first) && $this->writes->writing($body, $assign->var->name) === [$assign]) {
                $variables[$assign->var->name] = $assign->expr;
            }
        }

        return $variables;
    }

    /**
     * The array the variable holds where the statement returns it: the array written as its
     * first value, by a statement of the function's own body ahead of the return, then the
     * elements later statements set, `$data['key'] = ...` or `$data[] = ...`. A statement
     * after the first return of the body itself, which never runs, is left out; any other
     * change to the variable, and a first value that is no array as written, is not followed.
     */
    private function built(FunctionLike $function, string $variable, Return_ $return): BuiltArray
    {
        $body = $function->getStmts() ?? [];
        $writes = $this->writes->writing($body, $variable);
        $start = $writes[0] ?? null;
        $line = $return->getStartLine();

        if (! $start instanceof Assign || ! $start->var instanceof Variable || ! self::takesStep($body, $start, $return)) {
            return new BuiltArray([], $line, $start?->getStartLine() ?? $line);
        }

        $entries = $start->expr instanceof Array_ ? ArrayEntry::of($start->expr) : [];
        $unread = $start->expr instanceof Array_ ? null : $start->getStartLine();
        $inner = self::innerCode($body);
        // Nothing after the first return of the body itself ever runs.
        $end = array_find($body, static fn(Stmt $statement): bool => $statement instanceof Return_);

        foreach (array_slice($writes ?? [], 1) as $write) {
            $item = isset($inner[spl_object_id($write)]) ? null : self::element($write, $variable);

            if ($end !== null && ! self::isBefore($write, $end)) {
                continue;
            }

            if ($item === null) {
                $unread ??= $write->getStartLine();

                continue;
            }

            $entries[] = new ArrayEntry($item, self::takesStep($body, $write, $return));
        }

        return new BuiltArray($entries, $line, $unread, $this->variables($function, $start));
    }

    /**
     * Whether every run that reaches the return takes the step: a statement of the body
     * itself, not inside another, ahead of the return.
     *
     * @param array<Stmt> $body
     */
    private static function takesStep(array $body, Node $step, Return_ $return): bool
    {
        return self::isBefore($step, $return)
            && array_any($body, static fn(Stmt $statement): bool => $statement instanceof Expression && $statement->expr === $step);
    }

    private static function isBefore(Node $node, Node $other): bool
    {
        return $node->getStartFilePos() < $other->getStartFilePos();
    }

    /**
     * @param array<Stmt> $body
     *
     * @return array<int, true> the object ids of the nodes inside the functions and classes the
     *                          body declares, whose variables are not those of the body
     */
    private static function innerCode(array $body): array
    {
        $finder = new NodeFinder();
        $inner = [];

        foreach ($finder->find($body, static fn(Node $node): bool => $node instanceof FunctionLike || $node instanceof ClassLike) as $declaration) {
            foreach ($finder->find([$declaration], static fn(Node $node): bool => $node !== $declaration) as $node) {
                $inner[spl_object_id($node)] = true;
            }
        }

        return $inner;
    }

    /**
     * @return ArrayItem|null the element the write sets, `$data['key'] = $value` or
     *                        `$data[] = $value`, as an entry of an array written with its line;
     *                        null for any other write
     */
    private static function element(Node $write, string $variable): ?ArrayItem
    {
        if (! $write instanceof Assign || ! $write->var instanceof ArrayDimFetch) {
            return null;
        }

        $target = $write->var;

        return $target->var instanceof Variable && $target->var->name === $variable ? new ArrayItem($write->expr, $target->dim, attributes: $write->getAttributes()) : null;
    }
}
