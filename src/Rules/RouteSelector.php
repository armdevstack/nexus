<?php

declare(strict_types=1);

namespace Nexus\Rules;

/**
 * The routes a rule is about: those every part given holds for. A selector with no part is
 * about every route.
 */
final readonly class RouteSelector
{
    /**
     * @param list<Pattern> $uris the route has a URI one of them matches, without its leading
     *                            slash
     * @param list<string> $methods the route answers one of these HTTP methods, uppercase
     * @param list<Pattern> $middleware the route has a middleware for each of them
     * @param list<string> $writes the code of the route writes one of these models, each named
     *                             by its class or by its table
     * @param list<string> $uses the code of the route uses one of these models, named likewise
     */
    public function __construct(
        public array $uris = [],
        public array $methods = [],
        public array $middleware = [],
        public array $writes = [],
        public array $uses = [],
    ) {}

    /**
     * Whether the selector asks what the code of a route does with models, which Nexus can
     * tell only of a route whose action it reads.
     */
    public function asksOfCode(): bool
    {
        return $this->writes !== [] || $this->uses !== [];
    }
}
