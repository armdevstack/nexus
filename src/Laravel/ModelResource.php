<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Graph\SourceLocation;

/**
 * The resource Laravel gives a model when `toResource()` is called without one, and how it
 * comes to it.
 */
final readonly class ModelResource
{
    /**
     * @param string $resource the resource class
     * @param bool $declared whether a `#[UseResource]` attribute of the model names it, rather
     *                       than Laravel's naming rule
     * @param SourceLocation $location the attribute, or the resource class it is named after
     */
    public function __construct(
        public string $resource,
        public bool $declared,
        public SourceLocation $location,
    ) {}
}
