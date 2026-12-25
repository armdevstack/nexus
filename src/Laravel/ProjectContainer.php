<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\ContainerBindings;
use Override;

/**
 * What Laravel's service container builds in one project, as its bindings and facades say,
 * and the real-time facades Laravel makes for any class: `Facades\App\Billing` for
 * `App\Billing`.
 */
final readonly class ProjectContainer implements ContainerBindings
{
    /**
     * The namespace of the real-time facades, as `Illuminate\Foundation\AliasLoader` loads them.
     */
    private const string REAL_TIME_FACADES = 'Facades\\';

    /**
     * @param array<string, list<string>> $bindings each name the project binds => what the
     *                                              container builds or resolves in its place
     * @param array<string, string> $facades each facade class of the project, lowercase =>
     *                                       what it asks the container for
     */
    public function __construct(
        private array $bindings = [],
        private array $facades = [],
    ) {}

    /**
     * Follows the bindings and aliases one to the next, each once.
     */
    #[Override]
    public function boundTo(string $name): array
    {
        $found = [];
        $next = $this->bindings[$name] ?? [];

        while (($current = array_shift($next)) !== null) {
            if ($current !== $name && ! in_array($current, $found, true)) {
                $found[] = $current;
                array_push($next, ...$this->bindings[$current] ?? []);
            }
        }

        return $found;
    }

    /**
     * Looks the class up among the facades of the project, then takes a class in the
     * `Facades\` namespace for a real-time facade of the class it names.
     */
    #[Override]
    public function facadeRoot(string $class): ?string
    {
        $class = ltrim($class, '\\');

        return $this->facades[strtolower($class)]
            ?? (str_starts_with($class, self::REAL_TIME_FACADES) ? substr($class, strlen(self::REAL_TIME_FACADES)) : null);
    }
}
