<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\ClassIndex;

/**
 * What Blade looks the components of one project up in: the classes under the app namespace,
 * the views, and the directories registered for anonymous components.
 */
final readonly class BladeComponentScope
{
    /**
     * @param string|null $appNamespace the namespace of the app directory, such as `App\`
     * @param array<string, true> $views the views of the project, by name
     * @param list<AnonymousComponentPath> $paths the directories `Blade::anonymousComponentPath()`
     *                                            registers, in the order Blade looks in them
     */
    public function __construct(
        public ?string $appNamespace,
        public ClassIndex $classes,
        public array $views,
        public array $paths = [],
    ) {}
}
