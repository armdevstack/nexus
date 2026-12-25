<?php

declare(strict_types=1);

namespace Nexus\Php;

use PhpParser\Node;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\List_;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Block;
use PhpParser\Node\Stmt\Case_;
use PhpParser\Node\Stmt\Catch_;
use PhpParser\Node\Stmt\Do_;
use PhpParser\Node\Stmt\ElseIf_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\For_;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\If_;
use PhpParser\Node\Stmt\Switch_;
use PhpParser\Node\Stmt\TryCatch;
use PhpParser\Node\Stmt\While_;

/**
 * Walks the statements of a function in source order, as if every branch runs, and repeats
 * the body of a foreach over a known array once per entry with the loop variables set.
 */
final readonly class Unroller
{
    /**
     * The most times nested loops may repeat a statement; a larger loop runs once, with its
     * variables unknown, so a project cannot make the analysis explode.
     */
    private const int MAX_REPEATS = 1000;

    /**
     * @param VariableWrites $writes tells which variables code may change, so that they are
     *                               forgotten after a branch, a loop or a statement whose
     *                               effect is not followed
     */
    public function __construct(
        private VariableWrites $writes,
    ) {}

    /**
     * @param array<Stmt> $statements
     *
     * @return list<UnrolledStatement> every statement that holds no other statement, in the
     *                                  order it runs, until the budget is spent
     */
    public function unroll(array $statements, KnownValues $values, StatementBudget $budget): array
    {
        return $this->statements($statements, $values, 1, $budget)[0];
    }

    /**
     * What is known as each walk of the foreach starts: one for each entry of the known array
     * it walks, its variables set to the entry. A loop over an array the source does not
     * tell, or one whose walks would repeat a statement more than {@see self::MAX_REPEATS}
     * times with the loops around it, walks once, with every variable it may change
     * forgotten.
     *
     * @param int $repeats how many times the loops around it repeat its body
     *
     * @return list<KnownValues> none for a known empty array
     */
    public function walks(Foreach_ $loop, KnownValues $values, int $repeats = 1): array
    {
        $array = $values->resolve($loop->expr);
        $entries = $array instanceof Array_ ? $values->entries($array) : null;

        if ($entries === null || $repeats * count($entries) > self::MAX_REPEATS) {
            return [$this->forgetAssigned($loop, $values)];
        }

        $walks = [];

        foreach ($entries as $key => $value) {
            $walk = $this->assign($loop->valueVar, $value, $values);
            $walks[] = $loop->keyVar === null ? $walk : $this->assign($loop->keyVar, Ast::literal($key), $walk);
        }

        return $walks;
    }

    /**
     * @param array<Stmt> $statements
     *
     * @return array{list<UnrolledStatement>, KnownValues} the statements, and what the variables hold after them
     */
    private function statements(array $statements, KnownValues $values, int $repeats, StatementBudget $budget): array
    {
        $unrolled = [];

        foreach ($statements as $statement) {
            [$inner, $values] = $this->statement($statement, $values, $repeats, $budget);
            array_push($unrolled, ...$inner);
        }

        return [$unrolled, $values];
    }

    /**
     * @return array{list<UnrolledStatement>, KnownValues}
     */
    private function statement(Stmt $statement, KnownValues $values, int $repeats, StatementBudget $budget): array
    {
        if ($statement instanceof Foreach_) {
            return [$this->loop($statement, $values, $repeats, $budget), $this->forgetAssigned($statement, $values)];
        }

        $branch = $statement instanceof If_ ? $this->decidedBranch($statement, $values) : null;

        if ($branch !== null) {
            return $this->statements($branch, $values, $repeats, $budget);
        }

        $blocks = $this->blocks($statement);

        if ($blocks === []) {
            $unrolled = $budget->spend() ? [new UnrolledStatement($statement, $values)] : [];

            return [$unrolled, $this->afterAssignment($statement, $values)];
        }

        $unrolled = [];

        foreach ($blocks as $block) {
            array_push($unrolled, ...$this->statements($block, $values, $repeats, $budget)[0]);
        }

        return [$unrolled, $this->forgetAssigned($statement, $values)];
    }

    /**
     * @return list<UnrolledStatement>
     */
    private function loop(Foreach_ $loop, KnownValues $values, int $repeats, StatementBudget $budget): array
    {
        $walks = $this->walks($loop, $values, $repeats);
        $unrolled = [];

        foreach ($walks as $walk) {
            array_push($unrolled, ...$this->statements($loop->stmts, $walk, $repeats * count($walks), $budget)[0]);
        }

        return $unrolled;
    }

    /**
     * The statements of the one branch that runs, when the source decides the condition, such
     * as `if (is_string($column))` for a known column; null when any branch may run.
     *
     * @return array<Stmt>|null
     */
    private function decidedBranch(If_ $statement, KnownValues $values): ?array
    {
        $condition = $values->condition($statement->cond);

        if ($condition === true) {
            return $statement->stmts;
        }

        if ($condition === null || $statement->elseifs !== []) {
            return null;
        }

        return $statement->else->stmts ?? [];
    }

    /**
     * What the variables hold after a statement: what an assignment sets, to a variable, to
     * the variables of a destructuring, or to an element of a known array; and every other
     * variable the statement may change forgotten.
     */
    private function afterAssignment(Stmt $statement, KnownValues $values): KnownValues
    {
        $assignment = $statement instanceof Expression && $statement->expr instanceof Assign ? $statement->expr : null;

        if ($assignment === null) {
            return $this->forgetAssigned($statement, $values);
        }

        $target = $assignment->var;

        if ($target instanceof Variable || $target instanceof List_) {
            return $this->assign($target, $assignment->expr, $this->forgetAssigned($assignment->expr, $values));
        }

        if ($target instanceof ArrayDimFetch && $target->var instanceof Variable && is_string($target->var->name)) {
            return $this->forgetAssigned($assignment->expr, $values)->withElement($target->var->name, $target->dim, $assignment->expr);
        }

        return $this->forgetAssigned($statement, $values);
    }

    /**
     * Sets a variable, or each variable of a destructuring `[$a, $b]`, to what the value holds.
     */
    private function assign(Expr $target, Expr $value, KnownValues $values): KnownValues
    {
        if ($target instanceof Variable && is_string($target->name)) {
            return $values->with($target->name, $value);
        }

        if (! $target instanceof List_) {
            return $values;
        }

        $array = $values->resolve($value);
        $entries = ($array instanceof Array_ ? $values->entries($array) : null) ?? [];
        $nextIndex = 0;

        foreach ($target->items as $item) {
            $key = $item?->key === null ? $nextIndex++ : $values->string($item->key);

            if ($item === null) {
                continue;
            }

            $entry = $key === null ? null : $entries[$key] ?? null;
            $values = $entry === null ? $this->forget([$item->value], $values) : $this->assign($item->value, $entry, $values);
        }

        return $values;
    }

    /**
     * Forgets every variable the code may change, for code after a branch or a loop that may
     * or may not have run, and after a statement that changes them in ways not followed.
     */
    private function forgetAssigned(Node $code, KnownValues $values): KnownValues
    {
        $written = $this->writes->in([$code]);

        if ($written === null) {
            return $values->withoutVariables();
        }

        foreach ($written as $variable) {
            $values = $values->without($variable);
        }

        return $values;
    }

    /**
     * @param array<Expr|null> $targets
     */
    private function forget(array $targets, KnownValues $values): KnownValues
    {
        foreach ($targets as $target) {
            if ($target instanceof Variable && is_string($target->name)) {
                $values = $values->without($target->name);
            }

            if ($target instanceof List_) {
                $values = $this->forget(array_map(static fn(?ArrayItem $item): ?Expr => $item?->value, $target->items), $values);
            }
        }

        return $values;
    }

    /**
     * @return list<array<Stmt>> the blocks of a compound statement, each of which may run
     */
    private function blocks(Stmt $statement): array
    {
        return array_values(match (true) {
            $statement instanceof If_ => [
                $statement->stmts,
                ...array_map(static fn(ElseIf_ $elseIf): array => $elseIf->stmts, $statement->elseifs),
                $statement->else->stmts ?? [],
            ],
            $statement instanceof TryCatch => [
                $statement->stmts,
                ...array_map(static fn(Catch_ $catch): array => $catch->stmts, $statement->catches),
                $statement->finally->stmts ?? [],
            ],
            $statement instanceof Switch_ => array_map(static fn(Case_ $case): array => $case->stmts, $statement->cases),
            $statement instanceof Block, $statement instanceof While_, $statement instanceof Do_, $statement instanceof For_ => [$statement->stmts],
            default => [],
        });
    }
}
