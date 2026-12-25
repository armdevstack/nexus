<?php

declare(strict_types=1);

namespace Nexus\Api;

use Nexus\Graph\SourceLocation;

/**
 * One change of the JSON a resource gives, between the contract before and after.
 */
final readonly class ContractChange
{
    /**
     * @param string $resource the resource class
     * @param string $path the field the change is in, its name inside each object that holds
     *                     it after a dot and `[]` for the items of a list, as in
     *                     `author.name` or `tags[]`; empty for the resource itself
     * @param string|null $before the JSON before, as {@see FieldValue::key()} says it; null
     *                            where the field or the resource was not there
     * @param string|null $after the JSON after, said the same way; null where it is gone
     * @param SourceLocation|null $location where the code gives the field after, or gave it
     *                                      before where it is gone; null for a resource
     */
    public function __construct(
        public string $resource,
        public string $path,
        public ContractChangeKind $kind,
        public ?string $before,
        public ?string $after,
        public ?SourceLocation $location = null,
    ) {}
}
