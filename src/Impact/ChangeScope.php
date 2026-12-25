<?php

declare(strict_types=1);

namespace Nexus\Impact;

/**
 * Where a change sits in a class, which decides the code it can reach.
 */
enum ChangeScope: string
{
    /**
     * A method was added or changed: the change reaches whatever runs that method.
     */
    case Method = 'method';

    /**
     * The declaration, a property, a constant, a trait or the set of methods changed: the
     * change reaches every method run on the class or a subclass.
     */
    case Body = 'body';
}
