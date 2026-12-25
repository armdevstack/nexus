<?php

declare(strict_types=1);

namespace Nexus\Laravel;

/**
 * One route a statement of a route file registers to a controller method.
 */
final readonly class RouteRegistration
{
    /**
     * @param string $definition the code that registers the route, printed without comments
     *                           after the attributes of the groups around it: it differs
     *                           between two versions of the file exactly when the route does
     * @param int $line the line the statement starts on
     */
    public function __construct(
        public ControllerMethod $action,
        public string $definition,
        public int $line,
    ) {}
}
