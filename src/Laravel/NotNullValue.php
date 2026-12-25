<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Override;

/**
 * A value that is never null, as `$value ?? $default` and `whenNotNull()` give the value
 * only when it is not null.
 */
final readonly class NotNullValue implements FieldValue
{
    /**
     * @param AttributeValue|MemberValue|RelatedValue|ResourceValue $value a value that may be
     *                                                                null
     */
    private function __construct(
        public AttributeValue|MemberValue|RelatedValue|ResourceValue $value,
    ) {}

    /**
     * The value but null: each member of a union so, without null itself, and an attribute, a
     * member of one, a related model or an attribute of one, or a resource marked; any other
     * value as it is, which a scalar but null, an object and a list already are, and a value
     * Nexus cannot tell stays.
     */
    public static function of(FieldValue $value): FieldValue
    {
        return match (true) {
            $value instanceof UnionValue => UnionValue::of(...array_map(
                self::of(...),
                array_values(array_filter($value->members, static fn(FieldValue $member): bool => $member !== ScalarValue::Null)),
            )),
            $value instanceof AttributeValue, $value instanceof MemberValue, $value instanceof RelatedValue, $value instanceof ResourceValue => new self($value),
            default => $value,
        };
    }

    /**
     * The value, as in `non-null attribute summary`.
     */
    #[Override]
    public function key(): string
    {
        return "non-null {$this->value->key()}";
    }
}
