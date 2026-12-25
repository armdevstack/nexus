<?php

declare(strict_types=1);

namespace Nexus\Laravel;

/**
 * What an API resource gives a field of its JSON, as far as its code tells: a scalar, an
 * attribute of the model it wraps, a resource, an object, a list, one of several values, or
 * a value Nexus cannot tell.
 */
interface FieldValue
{
    /**
     * Says in words what JSON the value gives, as in `attribute title` or `string | null`:
     * two values that give the same JSON have the same key.
     */
    public function key(): string;
}
