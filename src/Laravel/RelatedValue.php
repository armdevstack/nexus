<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Override;

/**
 * A model a relation of the wrapped model loads, or an attribute of one, as a closure given to
 * `map()` of the relation receives each of its models, and as `pluck()` picks an attribute of
 * each, whose JSON the related model decides.
 */
final readonly class RelatedValue implements FieldValue
{
    /**
     * @param AttributeValue $relation the attribute of the wrapped model that loads the
     *                                 related models
     * @param string|null $attribute the attribute of the related model it reads; null for the
     *                               model itself
     */
    public function __construct(
        public AttributeValue $relation,
        public ?string $attribute = null,
    ) {}

    /**
     * Each related model, as in `attribute comments.*`, or an attribute of it, as in
     * `attribute comments.*->body`.
     */
    #[Override]
    public function key(): string
    {
        return "{$this->relation->key()}.*" . ($this->attribute === null ? '' : "->{$this->attribute}");
    }
}
