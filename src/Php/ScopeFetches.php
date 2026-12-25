<?php

declare(strict_types=1);

namespace Nexus\Php;

use PhpParser\Node\Expr;

/**
 * What the framework tells of the objects the expressions of one scope fetch through it, as
 * {@see FetchedObjects} tells it with the classes of the project and the scope given once.
 */
final readonly class ScopeFetches
{
    /**
     * @param FunctionScope $scope what the code around the expressions says about its variables
     */
    public function __construct(
        private FetchedObjects $framework,
        private ClassIndex $classes,
        private FunctionScope $scope,
    ) {}

    /**
     * The class of the one object the expression fetches, such as the model
     * `Post::findOrFail($id)` finds.
     */
    public function fetched(Expr $expression): ?string
    {
        return $this->framework->fetched($this->classes, $expression, $this->scope);
    }

    /**
     * The class of the objects the query the expression is gives, such as the model of
     * `Post::where(...)`.
     */
    public function queried(Expr $expression): ?string
    {
        return $this->framework->queried($this->classes, $expression, $this->scope);
    }

    /**
     * The class of the objects the expression holds, one or a collection of them, such as the
     * model of `Post::all()`.
     */
    public function held(Expr $expression): ?string
    {
        return $this->framework->held($this->classes, $expression, $this->scope);
    }
}
