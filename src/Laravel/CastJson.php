<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\ClassIndex;

/**
 * Tells the JSON an attribute gives through its cast: what json_encode() writes for the value
 * Eloquent casts a column that is not NULL to, a date as a string, a backed enum as the value
 * of its case. Through each cast Eloquent handles itself, NULL reads as null
 * ({@see CastTypes::keepsNull()}).
 */
final readonly class CastJson
{
    /**
     * The JSON of the scalars the cast types give, by the cast type as
     * HasAttributes::castAttribute() takes it. Each other primitive cast type gives an array,
     * an object or a collection of what the column holds.
     */
    private const array SCALARS = [
        'int' => ScalarValue::Integer,
        'integer' => ScalarValue::Integer,
        'real' => ScalarValue::Number,
        'float' => ScalarValue::Number,
        'double' => ScalarValue::Number,
        // asDecimal() gives the number as a string, with the precision of the cast.
        'decimal' => ScalarValue::String,
        'string' => ScalarValue::String,
        'bool' => ScalarValue::Boolean,
        'boolean' => ScalarValue::Boolean,
        // A date is a Carbon instance, which jsonSerialize() writes as a string.
        'date' => ScalarValue::String,
        'datetime' => ScalarValue::String,
        'custom_datetime' => ScalarValue::String,
        'immutable_date' => ScalarValue::String,
        'immutable_datetime' => ScalarValue::String,
        'immutable_custom_datetime' => ScalarValue::String,
        'timestamp' => ScalarValue::Integer,
        // The decrypted string, and the hash as the column holds it.
        'encrypted' => ScalarValue::String,
        'hashed' => ScalarValue::String,
    ];

    private const string LARAVEL_CASTS = 'illuminate\database\eloquent\casts\\';

    /**
     * Laravel's cast classes that give an instance of a class, in lowercase without their
     * namespace, by the class.
     */
    private const array INSTANCES = [
        'asstringable' => 'Illuminate\Support\Stringable',
        'asuri' => 'Illuminate\Support\Uri',
        'ashtmlstring' => 'Illuminate\Support\HtmlString',
    ];

    /**
     * @param CastTypes $types tells the cast types Eloquent handles itself
     * @param ClassJson $instances tells the JSON of the instance of a class a cast gives
     */
    public function __construct(
        private CastTypes $types,
        private ClassJson $instances,
    ) {}

    /**
     * @param string $cast as {@see ModelCasts} keeps it, such as `decimal:2` or a class
     *
     * @return FieldValue the JSON the attribute gives through the cast where its column is
     *                    not NULL; unknown where code Nexus does not read decides it, and where
     *                    the cast gives an array, an object or a collection of what the column
     *                    holds
     */
    public function of(ClassIndex $classes, string $cast): FieldValue
    {
        if (! $this->types->isEloquents($classes, $cast)) {
            return new UnknownValue();
        }

        $type = $this->types->castType($classes, $cast);
        $class = strtolower(ltrim(explode(':', $cast, 2)[0], '\\'));

        return match (true) {
            isset(self::SCALARS[$type]) => self::SCALARS[$type],
            // An enum cast gives the case.
            $classes->isEnum($cast) => $this->instances->of($classes, $cast),
            str_starts_with($class, self::LARAVEL_CASTS) => $this->laravelCast($classes, substr($class, strlen(self::LARAVEL_CASTS))),
            default => new UnknownValue(),
        };
    }

    /**
     * @param string $name the cast class in lowercase, without its namespace
     */
    private function laravelCast(ClassIndex $classes, string $name): FieldValue
    {
        return match (true) {
            isset(self::INSTANCES[$name]) => $this->instances->of($classes, self::INSTANCES[$name]),
            // BinaryCodec::decode() gives null for a blank value too.
            $name === 'asbinary' => UnionValue::of(ScalarValue::String, ScalarValue::Null),
            $name === 'asvector' => new ListValue(ScalarValue::Number),
            default => new UnknownValue(),
        };
    }
}
