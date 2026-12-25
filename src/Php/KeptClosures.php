<?php

declare(strict_types=1);

namespace Nexus\Php;

use PhpParser\Node\Expr\StaticCall;

/**
 * Tells the calls that hand the framework a closure to keep and run later, rather than as the
 * call runs: it runs the closure for an object of the class the code runs for, passed as its
 * first argument, as Eloquent runs `static::saving(fn ($post) => ...)` of a model's
 * `booted()` for each model of the class it saves.
 */
interface KeptClosures
{
    /**
     * @return string|null the name the framework keeps the closures given to the call under,
     *                     such as the event `saving`; null for a call that keeps none
     */
    public function keptAs(StaticCall $call): ?string;
}
