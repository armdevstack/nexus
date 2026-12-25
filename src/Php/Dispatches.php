<?php

declare(strict_types=1);

namespace Nexus\Php;

use PhpParser\Node\Expr;

/**
 * Tells which calls hand an object to the framework, which then runs methods of its own
 * choosing for it, such as `handle()` of a job it is given to dispatch, and which expressions
 * create one it may run methods of later, such as `toArray()` of a JSON resource it sends.
 */
interface Dispatches
{
    /**
     * @param Expr $call a call or the creation of an object, its names resolved
     * @param ScopeFetches $fetches tells the objects the expressions of the call's scope hold
     *                              through the framework, such as the models a call that
     *                              turns them into JSON resources is made on
     *
     * @return list<Handover> the objects the call hands over or creates, each once, with how;
     *                        none for any other expression
     */
    public function dispatched(Expr $call, ScopeFetches $fetches): array;
}
