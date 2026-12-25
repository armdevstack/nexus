<?php

declare(strict_types=1);

namespace Nexus\Impact;

/**
 * The methods of the project that render views, for a changed view to reach them.
 */
final readonly class ViewRenderers
{
    /**
     * @param array<string, ViewRenderer> $byMethod the declaring class and the method,
     *                                              lowercase, as `MethodCode::key()` names
     *                                              them => the renderer
     */
    public function __construct(
        public array $byMethod = [],
    ) {}

    /**
     * @param string $method as `MethodCode::key()` names it
     */
    public function of(string $method): ?ViewRenderer
    {
        return $this->byMethod[$method] ?? null;
    }
}
