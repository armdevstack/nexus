<?php

declare(strict_types=1);

namespace Nexus\Laravel;

/**
 * The controller method a route runs, as the router resolves the route's action.
 */
final readonly class ControllerMethod
{
    /**
     * @param string $class the controller, fully qualified without a leading backslash, as
     *                      the route spells it and `route:list` prints it
     * @param string $method the method, `__invoke` for a controller named alone
     */
    public function __construct(
        public string $class,
        public string $method,
    ) {}
}
