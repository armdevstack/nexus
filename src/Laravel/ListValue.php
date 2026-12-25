<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Override;

/**
 * A JSON array, as an array written without keys gives it.
 */
final readonly class ListValue implements FieldValue
{
    /**
     * @param FieldValue $items what each element of the list is
     */
    public function __construct(
        public FieldValue $items,
    ) {}

    /**
     * The elements, as in `list of string`.
     */
    #[Override]
    public function key(): string
    {
        return "list of {$this->items->key()}";
    }
}
