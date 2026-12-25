<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Graph\SourceLocation;

/**
 * The names a middleware of a route goes by: as `artisan route:list` prints it, which is the
 * class an alias stands for, with its parameters, such as
 * `Illuminate\Auth\Middleware\Authenticate:sanctum`, and as each alias of that class, such as
 * `auth:sanctum`.
 */
final readonly class MiddlewareNames
{
    /**
     * @param array<string, list<string>> $aliases each alias => the classes it may stand for,
     *                                             as the router resolves it
     * @param bool $knowsFramework whether the aliases Laravel itself gives were read; without
     *                             them only those of the project are known
     * @param list<SourceLocation> $unread the places that give aliases in a way Nexus cannot
     *                                     read
     */
    public function __construct(
        public array $aliases = [],
        public bool $knowsFramework = true,
        public array $unread = [],
    ) {}

    /**
     * @param string $middleware a middleware as a route gives it, its parameters after a colon
     *
     * @return list<string> the middleware as given, then as each alias of its class, with the
     *                      same parameters
     */
    public function of(string $middleware): array
    {
        $parts = explode(':', $middleware, 2);
        $class = ltrim($parts[0], '\\');
        $suffix = isset($parts[1]) ? ":{$parts[1]}" : '';
        $names = [$middleware];

        foreach ($this->aliases as $alias => $classes) {
            if (array_any($classes, static fn(string $aliased): bool => strcasecmp(ltrim($aliased, '\\'), $class) === 0)) {
                $names[] = $alias . $suffix;
            }
        }

        return array_values(array_unique($names));
    }
}
