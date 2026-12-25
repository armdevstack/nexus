<?php

declare(strict_types=1);

namespace Nexus\Php;

use PhpParser\Node\Expr;

/**
 * The array one return statement of a function gives, as the steps that build it tell.
 */
final readonly class BuiltArray
{
    /**
     * @param list<ArrayEntry> $entries the steps that put its elements in, in source order
     * @param int $line the line of the return statement
     * @param int|null $unread the first line that makes the array, or changes it, in a way
     *                         Nexus does not follow, so that it may hold other elements; null
     *                         when the steps tell every element
     * @param array<string, Expr> $variables the variables a statement of the function's own
     *                                       body sets ahead of the first step, which nothing
     *                                       else in the function changes, so that each step
     *                                       reads what it was set to => that expression, in
     *                                       source order
     */
    public function __construct(
        public array $entries,
        public int $line,
        public ?int $unread = null,
        public array $variables = [],
    ) {}
}
