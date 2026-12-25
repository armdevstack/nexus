<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\ClassIndex;
use PhpParser\Node\ComplexType;
use PhpParser\Node\Identifier;
use PhpParser\Node\IntersectionType;
use PhpParser\Node\Name;
use PhpParser\Node\NullableType;
use PhpParser\Node\UnionType;

/**
 * Tells the JSON json_encode() writes for a value of a type a function declares: a scalar for
 * a scalar type, what {@see ClassJson} tells for a class, and each member of a union or a
 * nullable type.
 */
final readonly class TypeJson
{
    /**
     * The scalar types, in lowercase, by the JSON of their values.
     */
    private const array SCALARS = [
        'int' => ScalarValue::Integer,
        'float' => ScalarValue::Number,
        'string' => ScalarValue::String,
        'bool' => ScalarValue::Boolean,
        'true' => ScalarValue::Boolean,
        'false' => ScalarValue::Boolean,
        'null' => ScalarValue::Null,
    ];

    /**
     * @param ClassJson $classes tells the JSON of an instance of a class
     */
    public function __construct(
        private ClassJson $classes,
    ) {}

    /**
     * @param Identifier|Name|ComplexType $type a declared type, its names resolved
     *
     * @return FieldValue the JSON of a value of the type; unknown for an array, an object,
     *                    `mixed`, an intersection and any type whose values Nexus cannot tell
     */
    public function of(ClassIndex $classes, Identifier|Name|ComplexType $type): FieldValue
    {
        return match (true) {
            $type instanceof NullableType => UnionValue::of($this->of($classes, $type->type), ScalarValue::Null),
            $type instanceof UnionType => UnionValue::of(...array_map(fn(Identifier|Name|IntersectionType $member): FieldValue => $this->of($classes, $member), $type->types)),
            $type instanceof Identifier => self::SCALARS[$type->toLowerString()] ?? new UnknownValue(),
            $type instanceof Name => $this->classes->of($classes, $type->toString()),
            default => new UnknownValue(),
        };
    }
}
