<?php

declare(strict_types=1);

namespace Nexus\Laravel;

/**
 * What a route file registers: the routes to controller methods, and every other statement,
 * which Nexus does not read as routes.
 */
final readonly class RegisteredRoutes
{
    /**
     * @param list<RouteRegistration> $registrations in source order
     * @param list<string> $other the code of each other statement, printed without comments
     *                            after the attributes of the groups around it, in source
     *                            order: a closure route, a view or redirect route, a group
     *                            that loads another file, a condition, a loop, or a route
     *                            whose action Nexus cannot read
     * @param list<string> $statements the code of every statement read, of both kinds, in
     *                                 source order: the router matches a request to the first
     *                                 route that fits, so the order is part of what a file does
     */
    public function __construct(
        public array $registrations = [],
        public array $other = [],
        public array $statements = [],
    ) {}

    /**
     * The routes one statement registers to controller methods.
     *
     * @param non-empty-list<RouteRegistration> $registrations
     */
    public static function registered(array $registrations): self
    {
        return new self($registrations, [], [$registrations[0]->definition]);
    }

    /**
     * A statement Nexus does not read as routes.
     *
     * @param string $code as {@see $other} holds it
     */
    public static function other(string $code): self
    {
        return new self([], [$code], [$code]);
    }

    /**
     * These routes, then those of the statements that follow.
     */
    public function plus(self $later): self
    {
        return new self(
            [...$this->registrations, ...$later->registrations],
            [...$this->other, ...$later->other],
            [...$this->statements, ...$later->statements],
        );
    }
}
