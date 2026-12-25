<?php

declare(strict_types=1);

namespace Nexus\Php;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\NodeTraverser;

/**
 * What a function, a method, a closure or the top of a file says about its variables, without
 * running it: the classes its parameters are declared with, every value an assignment gives
 * each variable, and the scope around a closure, whose variables it may take.
 */
final readonly class FunctionScope
{
    /**
     * @param array<string, list<string>> $parameters parameter => the classes its declared
     *                                                type names
     * @param array<string, list<Expr|null>> $values variable => each value an assignment gives
     *                                               it, in source order; null for one the
     *                                               source does not spell out, such as the
     *                                               element of a foreach, a reference or a
     *                                               compound assignment
     * @param list<string>|null $inherited the variables the scope takes from the one around
     *                                     it: the `use` list of a closure; null for every
     *                                     variable, as an arrow function takes them
     * @param FunctionScope|null $outer the scope around a closure or an arrow function; null
     *                                  for a function, a method or the top of a file
     * @param bool $opaque whether the code may set any variable, as `extract()` or `$$name` do
     */
    public function __construct(
        public array $parameters = [],
        public array $values = [],
        public ?array $inherited = [],
        public ?self $outer = null,
        public bool $opaque = false,
    ) {}

    /**
     * The scope of the function, method or closure, from its own body: the closures and
     * classes declared inside it have scopes of their own.
     *
     * @param FunctionScope|null $outer the scope the function is declared in, which a closure
     *                                  or an arrow function takes variables from
     */
    public static function of(FunctionLike $function, ?self $outer = null): self
    {
        $parameters = [];

        foreach ($function->getParams() as $parameter) {
            if ($parameter->var instanceof Variable && is_string($parameter->var->name)) {
                $parameters[$parameter->var->name] = Ast::typeNames($parameter->type);
            }
        }

        $inherited = match (true) {
            $function instanceof ArrowFunction => null,
            $function instanceof Closure => array_values(array_filter(array_map(
                static fn(Node\ClosureUse $use): ?string => is_string($use->var->name) ? $use->var->name : null,
                $function->uses,
            ), is_string(...))),
            default => [],
        };
        $body = $function instanceof ArrowFunction ? [$function->expr] : $function->getStmts() ?? [];
        [$values, $opaque] = self::collect($body);

        return new self(
            $parameters,
            $values,
            $inherited,
            $function instanceof Closure || $function instanceof ArrowFunction ? $outer : null,
            $opaque,
        );
    }

    /**
     * The scope of the code of a file outside its functions and classes, such as a routes
     * file.
     *
     * @param array<Node> $statements
     */
    public static function ofFile(array $statements): self
    {
        [$values, $opaque] = self::collect($statements);

        return new self(values: $values, opaque: $opaque);
    }

    /**
     * The scope the variable belongs to: this one when it is a parameter or an assignment
     * gives it a value here, else the scope around a closure that takes it; null when no scope
     * gives it a value, or when the code may set any variable.
     */
    public function owner(string $variable): ?self
    {
        if ($this->opaque) {
            return null;
        }

        if (isset($this->parameters[$variable]) || isset($this->values[$variable])) {
            return $this;
        }

        $takes = $this->inherited === null || in_array($variable, $this->inherited, true);

        return $takes ? $this->outer?->owner($variable) : null;
    }

    /**
     * @param array<Node> $code
     *
     * @return array{array<string, list<Expr|null>>, bool} the values, and whether the code may
     *                                                     set any variable
     */
    private static function collect(array $code): array
    {
        $writes = new ScopeWrites();
        new NodeTraverser($writes)->traverse($code);

        return [$writes->values(), $writes->isOpaque()];
    }
}
