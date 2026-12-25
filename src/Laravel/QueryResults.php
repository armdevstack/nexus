<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\Ast;
use Nexus\Php\ClassIndex;
use Nexus\Php\FetchedObjects;
use Nexus\Php\FunctionScope;
use Override;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;

/**
 * Tells which model an expression holds instances of, and whether one instance, as Eloquent
 * queries give them: a query that starts at a model, or at a relation of one model, and ends
 * in a method that runs it, such as `Post::where(...)->paginate()` or
 * `$post->comments()->latest()->first()`, a relation of one model read as a property, such as
 * `$comment->post`, a variable every value of which is such a query, or a parameter declared
 * with the model. Anything else is not read.
 */
final readonly class QueryResults implements FetchedObjects
{
    /**
     * The methods of a query that run it and give models: one, a collection, a page or a
     * lazy collection of them.
     */
    private const array RUNS = [
        'find', 'findorfail', 'findornew', 'findor', 'findmany', 'first', 'firstorfail', 'firstor', 'firstornew',
        'firstorcreate', 'firstwhere', 'sole', 'create', 'createquietly', 'forcecreate', 'updateorcreate', 'make',
        'get', 'all', 'paginate', 'simplepaginate', 'cursorpaginate', 'cursor', 'lazy', 'lazybyid', 'lazybyiddesc',
    ];

    /**
     * Those of the methods that run a query which give one model, or none.
     */
    private const array FINDS_ONE = [
        'find', 'findorfail', 'findornew', 'findor', 'first', 'firstorfail', 'firstor', 'firstornew', 'firstorcreate',
        'firstwhere', 'sole', 'create', 'createquietly', 'forcecreate', 'updateorcreate', 'make',
    ];

    /**
     * The methods of a query that turn it into something other than a query of the model,
     * such as a query of the database without the model.
     */
    private const array LEAVES = ['tobase', 'getquery', 'pluck', 'value', 'toarray', 'tojson', 'toraw', 'tosql', 'getrelation'];

    /**
     * The methods of models, of collections and of pages of them that give the same models
     * back.
     */
    private const array KEEPS = [
        'withquerystring', 'appends', 'fragment', 'load', 'loadmissing', 'loadcount', 'loadsum', 'loadavg', 'loadmin',
        'loadmax', 'loadexists', 'loadaggregate', 'loadmorph', 'append', 'makehidden',
        'makevisible', 'fresh', 'refresh', 'sortby', 'sortbydesc', 'values', 'filter', 'reject', 'unique', 'reverse', 'take',
        'skip', 'slice', 'keyby', 'where', 'wherein', 'wherenotin', 'wherenull', 'wherenotnull', 'first', 'last', 'find',
        'firstwhere', 'each', 'items', 'getcollection',
    ];

    /**
     * Those of the methods that keep models which pick one model of a collection, or none.
     */
    private const array PICKS_ONE = ['first', 'last', 'find', 'firstwhere'];

    /**
     * The methods of a query, or of the models it gives, that pick or add columns of their
     * own, so that the models may hold attributes their table does not have.
     */
    private const array SHAPES = [
        'select', 'addselect', 'selectraw', 'selectsub', 'withcount', 'withsum', 'withavg', 'withmin', 'withmax',
        'withexists', 'withaggregate', 'join', 'joinsub', 'joinlateral', 'leftjoin', 'leftjoinsub', 'leftjoinlateral',
        'rightjoin', 'rightjoinsub', 'crossjoin', 'crossjoinsub', 'fromsub', 'fromraw', 'loadcount', 'loadsum', 'loadavg',
        'loadmin', 'loadmax', 'loadexists', 'loadaggregate',
    ];

    /**
     * How deep a value is followed through method calls and variables, far more than real code
     * chains or assigns them.
     */
    private const int MAX_DEPTH = 64;

    /**
     * @param Eloquent $eloquent tells which classes are models
     * @param ModelRelations $relations tells the relations of a model
     */
    public function __construct(
        private Eloquent $eloquent,
        private ModelRelations $relations,
    ) {}

    /**
     * The model whose instances the expression holds; null when the source does not show
     * one.
     *
     * @param FunctionScope $scope what the code around the expression says about its variables
     * @param QueryMemo $memo what the variables of the file were found to hold, shared by the
     *                        expressions of one file so that each variable is followed once
     */
    public function modelOf(ClassIndex $classes, Expr $expression, FunctionScope $scope, QueryMemo $memo = new QueryMemo()): ?string
    {
        return $this->resultsOf($classes, $expression, $scope, $memo)?->model;
    }

    /**
     * The models the expression holds, and whether their query picks columns of its own;
     * null when the source does not show models.
     *
     * @param FunctionScope $scope what the code around the expression says about its variables
     * @param QueryMemo $memo what the variables of the file were found to hold
     */
    public function resultsOf(ClassIndex $classes, Expr $expression, FunctionScope $scope, QueryMemo $memo = new QueryMemo()): ?QueryValue
    {
        $value = $this->value($classes, $expression, $scope, [], 0, $memo);

        return $value !== null && $value->results ? $value : null;
    }

    /**
     * The model of the one instance the expression holds, such as the one
     * `Post::findOrFail($id)` finds; null when the source does not show one, or shows a
     * collection or a page of them.
     */
    #[Override]
    public function fetched(ClassIndex $classes, Expr $expression, FunctionScope $scope): ?string
    {
        $results = $this->resultsOf($classes, $expression, $scope);

        return $results !== null && $results->one ? $results->model : null;
    }

    /**
     * The model of the query the expression is, which has not run, such as `Post::where(...)`
     * or `$post->comments()`; null when the source does not show one.
     */
    #[Override]
    public function queried(ClassIndex $classes, Expr $expression, FunctionScope $scope): ?string
    {
        $value = $this->value($classes, $expression, $scope, [], 0, new QueryMemo());

        return $value !== null && ! $value->results ? $value->model : null;
    }

    /**
     * The model whose instances the expression holds, one or many, as {@see modelOf()} tells
     * it.
     */
    #[Override]
    public function held(ClassIndex $classes, Expr $expression, FunctionScope $scope): ?string
    {
        return $this->modelOf($classes, $expression, $scope);
    }

    /**
     * @param array<string, QueryValue> $known variables whose value is settled, for a value
     *                                         given in terms of the variable itself
     */
    private function value(ClassIndex $classes, Expr $expression, FunctionScope $scope, array $known, int $depth, QueryMemo $memo): ?QueryValue
    {
        if ($depth > self::MAX_DEPTH) {
            return null;
        }

        return match (true) {
            $expression instanceof Variable => is_string($expression->name)
                ? $known[$expression->name] ?? $this->variable($classes, $expression->name, $scope, $depth + 1, $memo)
                : null,
            $expression instanceof MethodCall, $expression instanceof NullsafeMethodCall => $this->step(
                $classes,
                $this->value($classes, $expression->var, $scope, $known, $depth + 1, $memo),
                $expression->name instanceof Identifier ? $expression->name->toString() : null,
            ),
            $expression instanceof PropertyFetch, $expression instanceof NullsafePropertyFetch => $this->loaded(
                $classes,
                $this->value($classes, $expression->var, $scope, $known, $depth + 1, $memo),
                $expression->name instanceof Identifier ? $expression->name->toString() : null,
            ),
            $expression instanceof StaticCall => $this->start($classes, $expression),
            default => null,
        };
    }

    /**
     * A static call on a model, such as `Post::query()` or `Post::find(1)`. A static method
     * the project declares on the model may return anything, so it is not read.
     */
    private function start(ClassIndex $classes, StaticCall $call): ?QueryValue
    {
        $method = Ast::methodName($call);
        $class = $call->class instanceof Name && ! $call->class->isSpecialClassName() ? $classes->find($call->class->toString()) : null;

        if ($class === null || $method === null || ! $this->eloquent->isModel($classes, $class) || $classes->methodOwner($class->name, $method) !== null) {
            return null;
        }

        return $this->step($classes, new QueryValue($class->name, false), $method);
    }

    /**
     * What a call of the method makes of the value: a relation of one model is a query of the
     * model it relates to.
     */
    private function step(ClassIndex $classes, ?QueryValue $value, ?string $method): ?QueryValue
    {
        $method = $method === null ? null : strtolower($method);

        if ($value === null || $method === null) {
            return null;
        }

        $shaped = $value->shaped || in_array($method, self::SHAPES, true);
        $relation = $value->results && $value->one ? $this->relations->of($classes, $value->model, $method) : null;

        if ($relation !== null) {
            return new QueryValue($relation->related, false);
        }

        if ($value->results) {
            return in_array($method, self::KEEPS, true) ? new QueryValue($value->model, true, $shaped, $value->one || in_array($method, self::PICKS_ONE, true)) : null;
        }

        return match (true) {
            in_array($method, self::RUNS, true) => new QueryValue($value->model, true, $shaped, in_array($method, self::FINDS_ONE, true)),
            in_array($method, self::LEAVES, true) => null,
            default => new QueryValue($value->model, false, $shaped),
        };
    }

    /**
     * What reading the property of the value gives: a relation of one model, read as a
     * property, loads the model it relates to, or a collection of them.
     */
    private function loaded(ClassIndex $classes, ?QueryValue $value, ?string $property): ?QueryValue
    {
        $relation = $value !== null && $value->results && $value->one && $property !== null ? $this->relations->of($classes, $value->model, $property) : null;

        return $relation === null ? null : new QueryValue($relation->related, true, one: $relation->one);
    }

    /**
     * The value every assignment and the declared type give the variable, when they agree.
     * A value given in terms of the variable itself, such as `$query = $query->where(...)`,
     * must keep it as the others leave it. Each variable is followed once per file.
     */
    private function variable(ClassIndex $classes, string $name, FunctionScope $scope, int $depth, QueryMemo $memo): ?QueryValue
    {
        $owner = $scope->owner($name);

        return $owner === null ? null : $memo->variable($owner, $name, fn(): ?QueryValue => $this->assigned($classes, $name, $owner, $depth, $memo));
    }

    /**
     * @param FunctionScope $owner the scope that gives the variable its values
     */
    private function assigned(ClassIndex $classes, string $name, FunctionScope $owner, int $depth, QueryMemo $memo): ?QueryValue
    {

        $types = $owner->parameters[$name] ?? [];
        $values = $owner->values[$name] ?? [];
        $own = array_filter($values, static fn(?Expr $value): bool => $value !== null && self::root($value) === $name);
        $settled = array_diff_key($values, $own);
        $found = $types === [] ? [] : [$this->parameter($classes, $types)];

        foreach ($settled as $value) {
            $found[] = $value === null ? null : $this->value($classes, $value, $owner, [], $depth, $memo);
        }

        $agreed = $this->agreed($found);

        if ($agreed === null) {
            return null;
        }

        foreach ($own as $value) {
            if (! $agreed->equals($this->value($classes, $value, $owner, [$name => $agreed], $depth, $memo))) {
                return null;
            }
        }

        return $agreed;
    }

    /**
     * @param list<string> $types
     */
    private function parameter(ClassIndex $classes, array $types): ?QueryValue
    {
        $class = count($types) === 1 ? $classes->find($types[0]) : null;

        return $class !== null && $this->eloquent->isModel($classes, $class) ? new QueryValue($class->name, true, one: true) : null;
    }

    /**
     * @param list<QueryValue|null> $values
     *
     * @return QueryValue|null the value they all hold, one model only when each value is
     */
    private function agreed(array $values): ?QueryValue
    {
        $first = $values[0] ?? null;

        if ($first === null || ! array_all($values, static fn(?QueryValue $value): bool => $first->equals($value))) {
            return null;
        }

        return new QueryValue($first->model, $first->results, $first->shaped, array_all($values, static fn(?QueryValue $value): bool => $value?->one === true));
    }

    /**
     * The variable a chain of method calls starts at, such as `$query` of
     * `$query->where(...)->get()`.
     */
    private static function root(Expr $expression): ?string
    {
        while ($expression instanceof MethodCall || $expression instanceof NullsafeMethodCall) {
            $expression = $expression->var;
        }

        return $expression instanceof Variable && is_string($expression->name) ? $expression->name : null;
    }
}
