<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Override;

/**
 * What a property or a method of an attribute of the wrapped model gives, read as
 * `$this->status?->value` or `$this->created_at->toIso8601String()`, whose JSON the object
 * the attribute holds decides: a date, or a case of an enum.
 */
final readonly class MemberValue implements FieldValue
{
    /**
     * @param AttributeValue $attribute the attribute the member is read from
     * @param string $member the property or the method, as the code names it
     * @param bool $isCall whether the member is a method the code calls
     * @param bool $isNullsafe whether the code reads it with `?->`, which gives null for an
     *                         attribute that is null
     */
    public function __construct(
        public AttributeValue $attribute,
        public string $member,
        public bool $isCall,
        public bool $isNullsafe,
    ) {}

    /**
     * The member of the attribute, as in `attribute created_at?->toIso8601String()`.
     */
    #[Override]
    public function key(): string
    {
        return $this->attribute->key() . ($this->isNullsafe ? '?->' : '->') . $this->member . ($this->isCall ? '()' : '');
    }
}
