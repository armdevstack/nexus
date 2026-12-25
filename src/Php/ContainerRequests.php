<?php

declare(strict_types=1);

namespace Nexus\Php;

use PhpParser\Node\Expr;

/**
 * Tells which expressions ask the service container of the framework for an object, so a call
 * made on that object, and a variable that holds it, count as made on the class asked for.
 */
interface ContainerRequests
{
    /**
     * @param Expr $expression its names resolved
     *
     * @return string|null what the expression asks the container for: a class, such as
     *                     `App\Billing` for `app(Billing::class)`, or a name the project binds,
     *                     such as `billing` for `app('billing')`; null for any other expression
     */
    public function requested(Expr $expression): ?string;
}
