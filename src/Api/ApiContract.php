<?php

declare(strict_types=1);

namespace Nexus\Api;

/**
 * The JSON the API resources of a project give, as far as Nexus can tell, with why it cannot
 * tell more: the contract an API client relies on.
 */
final readonly class ApiContract
{
    /**
     * @param array<string, TypedValue> $resources resource class => the JSON it gives, sorted
     *                                             by class
     */
    public function __construct(
        public array $resources,
    ) {}
}
