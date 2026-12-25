<?php

declare(strict_types=1);

namespace Nexus\Rules;

/**
 * A rule a project sets for its routes: every route the selector is about must have the
 * middleware the rule requires, such as "a route that writes users has a `can` middleware",
 * or ask whether the user may, by such a middleware or in its code.
 */
final readonly class Rule
{
    /**
     * The `can` middleware by its alias, and by the class behind it, with or without the
     * ability and the models it asks about, as `artisan route:list` prints it.
     */
    private const array CAN_MIDDLEWARE = ['can:*', 'Illuminate\Auth\Middleware\Authorize', 'Illuminate\Auth\Middleware\Authorize:*'];

    /**
     * @param string $name what the findings of the rule are filed under
     * @param list<Pattern> $required the route must have a middleware for each of them
     * @param list<Pattern> $anyOf the route must have a middleware for one of them; none
     *                             asks nothing
     * @param bool $authorization the route must ask whether the user may: by a `can`
     *                            middleware, or in the code it runs
     */
    public function __construct(
        public string $name,
        public RouteSelector $routes,
        public array $required = [],
        public array $anyOf = [],
        public bool $authorization = false,
    ) {}

    /**
     * What a route with these middleware lacks of what the rule requires, in words: each
     * required middleware it has none for, and the choice it has none of.
     *
     * @param list<string> $middleware
     * @param bool $authorizesInCode whether the code of the route asks whether the user may,
     *                               or may for all Nexus can tell
     *
     * @return list<string> nothing for a route that keeps the rule
     */
    public function missing(array $middleware, bool $authorizesInCode = false): array
    {
        $missing = array_map(
            static fn(Pattern $pattern): string => "the middleware {$pattern->text}",
            array_values(array_filter($this->required, static fn(Pattern $pattern): bool => ! $pattern->matchesAny($middleware))),
        );
        $hasOne = $this->anyOf === [] || array_any($this->anyOf, static fn(Pattern $pattern): bool => $pattern->matchesAny($middleware));

        $missing = $hasOne ? $missing : [...$missing, 'one of the middleware ' . implode(', ', array_map(static fn(Pattern $pattern): string => $pattern->text, $this->anyOf))];

        return ! $this->authorization || $authorizesInCode || $this->hasCan($middleware) ? $missing : [...$missing, 'authorization, by a can middleware or in its code'];
    }

    /**
     * Whether a `can` middleware, which asks a gate or a policy, is among those of a route.
     *
     * @param list<string> $middleware
     */
    public function hasCan(array $middleware): bool
    {
        return array_any(self::CAN_MIDDLEWARE, static fn(string $can): bool => new Pattern($can)->matchesAny($middleware));
    }

    /**
     * Whether the rule names a middleware, in what it is about or what it requires, or asks
     * for a `can` one: what the aliases of the middleware decide.
     */
    public function namesMiddleware(): bool
    {
        return $this->routes->middleware !== [] || $this->required !== [] || $this->anyOf !== [] || $this->authorization;
    }
}
