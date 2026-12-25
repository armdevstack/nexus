<?php

declare(strict_types=1);

namespace Nexus\Php;

use PhpParser\Node\Expr;

/**
 * Tells which expressions fetch an object through the framework, such as a model a query
 * finds, so a call made on a variable that holds it counts as made on the very class of the
 * object, which the code names nowhere as the class of the variable; and which expressions
 * are a query of the objects of a class, whose calls the framework runs for that class.
 */
interface FetchedObjects
{
    /**
     * @param ClassIndex $classes the classes of the project, which tell what the expression
     *                            fetches, such as whether the class a query starts at is a
     *                            model
     * @param Expr $expression its names resolved
     * @param FunctionScope $scope what the code around the expression says about its variables
     *
     * @return string|null the class of the one object the expression fetches, such as
     *                     `App\Models\Post` for `Post::findOrFail($id)`; null for an
     *                     expression that fetches none, or more than one, as far as the
     *                     source tells
     */
    public function fetched(ClassIndex $classes, Expr $expression, FunctionScope $scope): ?string;

    /**
     * @param ClassIndex $classes the classes of the project, which tell what the expression is
     * @param Expr $expression its names resolved
     * @param FunctionScope $scope what the code around the expression says about its variables
     *
     * @return string|null the class of the objects the query the expression is gives, such as
     *                     `App\Models\Post` for `Post::where(...)` or `App\Models\Comment`
     *                     for `$post->comments()`; null for an expression that is no such
     *                     query, as far as the source tells
     */
    public function queried(ClassIndex $classes, Expr $expression, FunctionScope $scope): ?string;

    /**
     * @param ClassIndex $classes the classes of the project, which tell what the expression
     *                            holds
     * @param Expr $expression its names resolved
     * @param FunctionScope $scope what the code around the expression says about its variables
     *
     * @return string|null the class of the objects the expression holds, one or a collection
     *                     of them, such as `App\Models\Post` for `Post::latest()->get()` or a
     *                     parameter declared `Post $post`, or `App\Models\Comment` for
     *                     `$post->comments`; null for an expression that holds none, as far as
     *                     the source tells
     */
    public function held(ClassIndex $classes, Expr $expression, FunctionScope $scope): ?string;
}
