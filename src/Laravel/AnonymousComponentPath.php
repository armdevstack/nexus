<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Graph\SourceLocation;

/**
 * A directory of anonymous Blade components that `Blade::anonymousComponentPath()` registers.
 */
final readonly class AnonymousComponentPath
{
    /**
     * @param string|null $directory relative to the project root; null when Nexus cannot read
     *                               it from the code
     * @param string|null $prefix the namespace its components are written in, as `<x-ui::button>`
     *                            for `ui`; null for components written without one
     * @param SourceLocation $location the registration
     */
    public function __construct(
        public ?string $directory,
        public ?string $prefix,
        public SourceLocation $location,
    ) {}
}
