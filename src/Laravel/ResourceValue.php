<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Override;

/**
 * A JSON resource the field holds, which Laravel turns into JSON of its own: one resource, or
 * a collection of resources of the class, as its `collection()` creates it.
 */
final readonly class ResourceValue implements FieldValue
{
    /**
     * @param string $class the resource class
     * @param bool $collection whether the field holds a collection of resources of the class,
     *                         a list in the JSON
     * @param FieldValue $wraps what the resource is given to wrap; a resource that wraps null
     *                          gives null
     */
    public function __construct(
        public string $class,
        public bool $collection,
        public FieldValue $wraps,
    ) {}

    /**
     * The resource and what it wraps, as in `resource App\Http\Resources\UserResource of
     * attribute author`, with `resources` for a collection.
     */
    #[Override]
    public function key(): string
    {
        return ($this->collection ? 'resources ' : 'resource ') . "{$this->class} of {$this->wraps->key()}";
    }

    /**
     * Whether the JSON may be null rather than the JSON of the class: one resource gives null
     * where what it wraps may be null, a value Nexus cannot tell among them; a collection
     * always gives a list.
     */
    public function givesNull(): bool
    {
        return !$this->collection && self::mayBeNull($this->wraps);
    }

    private static function mayBeNull(FieldValue $value): bool
    {
        return match (true) {
            $value instanceof UnionValue => array_any($value->members, self::mayBeNull(...)),
            $value instanceof ScalarValue => $value === ScalarValue::Null,
            default => !($value instanceof ObjectValue || $value instanceof ListValue || $value instanceof self || $value instanceof NotNullValue),
        };
    }
}
