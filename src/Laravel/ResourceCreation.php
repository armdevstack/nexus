<?php

declare(strict_types=1);

namespace Nexus\Laravel;

/**
 * A place in the code that creates an API resource, with the model it gives the resource
 * when the source shows one.
 */
final readonly class ResourceCreation
{
    /**
     * @param string $resource the resource class
     * @param string|null $model the model whose instances the resource is given; null when the
     *                           source does not show one
     * @param int $line the line of the call
     * @param bool $shaped whether the query that gives the model picks or adds columns of its
     *                     own, so that the model may hold attributes its table does not have
     */
    public function __construct(
        public string $resource,
        public ?string $model,
        public int $line,
        public bool $shaped = false,
    ) {}
}
