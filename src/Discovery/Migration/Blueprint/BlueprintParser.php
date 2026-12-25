<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration\Blueprint;

use Nexus\Discovery\Migration\Change\TableOperation;
use Nexus\Discovery\Migration\MigrationContext;
use Nexus\Php\Ast;
use Nexus\Php\KnownValues;
use Nexus\Php\MethodChain;
use Nexus\Php\Unroller;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PhpParser\NodeFinder;

/**
 * Reads a blueprint callback, `function (Blueprint $table) { ... }`, into the operations it
 * makes on its table. Each statement on the blueprint goes to the {@see BlueprintMethod}
 * registered for its method; loops over known arrays, the migration's helper methods the
 * blueprint is passed to and `$table->after()` callbacks are followed, and an unknown method
 * or a blueprint passed anywhere else is reported.
 */
final readonly class BlueprintParser
{
    /**
     * @var array<string, array{string, BlueprintMethod}> lowercase name => the name as the
     *                                                    method knows it, and the method
     */
    private array $methods;

    /**
     * @param list<BlueprintMethod> $methods the supported Blueprint methods; when two claim the
     *                                       same name, the first wins
     */
    public function __construct(
        private Unroller $unroller,
        array $methods,
    ) {
        $byName = [];

        foreach ($methods as $method) {
            foreach ($method->names() as $name) {
                $byName[strtolower($name)] ??= [$name, $method];
            }
        }

        $this->methods = $byName;
    }

    /**
     * The operations a blueprint callback, such as the one of `Schema::create()` or
     * `Schema::table()`, makes on the table, in the order they run; none when the callback
     * takes no blueprint.
     *
     * @param KnownValues $values what the source says about variables inside the callback
     *
     * @return list<TableOperation>
     */
    public function parse(Closure|ArrowFunction $callback, string $table, MigrationContext $migration, KnownValues $values): array
    {
        $variable = $this->parameter($callback, 0);

        return $variable === null ? [] : $this->operations($callback, new BlueprintScope($table, $variable, $migration, $values));
    }

    /**
     * @return list<TableOperation>
     */
    private function operations(FunctionLike $function, BlueprintScope $scope): array
    {
        if ($function instanceof ArrowFunction) {
            return $this->expressionOperations($function->expr, $scope);
        }

        $operations = [];

        foreach ($this->unroller->unroll($function->getStmts() ?? [], $scope->values, $scope->migration->budget) as $statement) {
            foreach ($this->expressions($statement->statement) as $expression) {
                array_push($operations, ...$this->expressionOperations($expression, $scope->with($statement->values)));
            }
        }

        return $operations;
    }

    /**
     * @return list<TableOperation>
     */
    private function expressionOperations(Expr $expression, BlueprintScope $scope): array
    {
        $chain = MethodChain::of($expression);

        if ($chain !== null && $chain->isRootedAt($scope->variable)) {
            return $this->afterOperations($chain, $scope) ?? $this->chainOperations($chain, $scope);
        }

        $helper = $this->helper($expression, $scope);

        if ($helper !== null) {
            return $helper[1] === null ? [] : $this->operations($helper[0], $helper[1]);
        }

        if ($expression instanceof CallLike && $this->blueprintPosition($expression, $scope->variable) !== null) {
            $scope->migration->notice('The blueprint is passed to code that Nexus does not follow; the changes made there are not read.', $expression);
        }

        return [];
    }

    /**
     * @return list<TableOperation>
     */
    private function chainOperations(MethodChain $chain, BlueprintScope $scope): array
    {
        $definition = $chain->first();
        $name = Ast::methodName($definition);

        if ($name === null) {
            return [];
        }

        // Blueprint's methods are PHP methods, so their names are not case-sensitive.
        $known = $this->methods[strtolower($name)] ?? null;

        if ($known === null) {
            $scope->migration->notice("Unknown blueprint method {$name}(); a macro or a newer Laravel feature.", $definition);

            return [];
        }

        [$name, $method] = $known;

        return $method->operations(new BlueprintCall(
            $name,
            $chain,
            $scope->table,
            $scope->migration->location($definition),
            $scope->migration->classes,
            $scope->migration->diagnostics,
            $scope->values,
            $scope->migration->unread,
        ));
    }

    /**
     * A call such as `$this->addAuditColumns($table)` to a method of the migration.
     *
     * @return array{ClassMethod, ?BlueprintScope}|null the helper and the scope inside it, null
     *                                                  when the helper is already being expanded
     */
    private function helper(Expr $expression, BlueprintScope $scope): ?array
    {
        if (! $expression instanceof MethodCall || ! $expression->var instanceof Variable || $expression->var->name !== 'this') {
            return null;
        }

        $name = Ast::methodName($expression);
        $method = $name === null ? null : $scope->migration->class->getMethod($name);
        $position = $this->blueprintPosition($expression, $scope->variable);
        $variable = $method === null || $position === null ? null : $this->parameter($method, $position);

        return $method === null || $variable === null ? null : [$method, $scope->enter($method, $expression, $variable)];
    }

    private function blueprintPosition(CallLike $call, string $variable): ?int
    {
        $arguments = array_values(array_filter(
            $call->getRawArgs(),
            static fn(object $argument): bool => $argument instanceof Arg,
        ));

        return array_find_key(
            $arguments,
            static fn(Arg $argument): bool => $argument->value instanceof Variable && $argument->value->name === $variable,
        );
    }

    /**
     * `$table->after('id', function (Blueprint $table) { ... })`: the columns the callback
     * adds, which Laravel places after the column.
     *
     * @return list<TableOperation>|null null when the chain is not such a call
     */
    private function afterOperations(MethodChain $chain, BlueprintScope $scope): ?array
    {
        $call = $chain->first();
        $argument = Ast::argument($call, 1, 'callback');

        if (count($chain->calls) !== 1 || strcasecmp(Ast::methodName($call) ?? '', 'after') !== 0 || $argument === null) {
            return null;
        }

        $callback = $scope->values->resolve($argument);

        if (! $callback instanceof Closure && ! $callback instanceof ArrowFunction) {
            $scope->migration->notice('The callback passed to after() cannot be read from the source; the columns it adds are not read.', $call);

            return [];
        }

        return $this->operations($callback, $scope->inside($callback, $this->parameter($callback, 0) ?? $scope->variable));
    }

    private function parameter(FunctionLike $function, int $position): ?string
    {
        $variable = ($function->getParams()[$position] ?? null)?->var;

        return $variable instanceof Variable && is_string($variable->name) ? $variable->name : null;
    }

    /**
     * @return list<Expr> the expression statements in a statement, closures included, in source order
     */
    private function expressions(Stmt $statement): array
    {
        return array_values(array_map(
            static fn(Expression $expression): Expr => $expression->expr,
            new NodeFinder()->findInstanceOf([$statement], Expression::class),
        ));
    }
}
