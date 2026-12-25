<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Override;

/**
 * The JSON array a chain of collection methods gives of the models a relation of the wrapped
 * model loads, as `$this->comments->pluck('body')` and `map()` give it where the relation
 * loads a collection of models, whose keys stay those of a list.
 */
final readonly class RelatedListValue implements FieldValue
{
    /**
     * @param AttributeValue $relation the attribute of the wrapped model that loads the
     *                                 related models
     * @param FieldValue $items what each element of the list is
     */
    public function __construct(
        public AttributeValue $relation,
        public FieldValue $items,
    ) {}

    /**
     * The elements and the relation, as in `list of attribute comments.*->body over attribute
     * comments`.
     */
    #[Override]
    public function key(): string
    {
        return "list of {$this->items->key()} over {$this->relation->key()}";
    }
}
