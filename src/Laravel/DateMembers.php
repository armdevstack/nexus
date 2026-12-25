<?php

declare(strict_types=1);

namespace Nexus\Laravel;

/**
 * Tells the JSON what a method or a property of a date gives, as the Carbon objects Eloquent
 * casts dates to declare it: the formats of `toIso8601String()`, `format()` and their kin give
 * text, and the parts of a date, as `year` and `timestamp`, give integers.
 */
final readonly class DateMembers
{
    /**
     * Each method, lowercase as PHP compares methods => the JSON of what it returns, which
     * Carbon declares never null.
     */
    private const array METHODS = [
        'diffforhumans' => ScalarValue::String,
        'format' => ScalarValue::String,
        'isoformat' => ScalarValue::String,
        'translatedformat' => ScalarValue::String,
        'toatomstring' => ScalarValue::String,
        'tocookiestring' => ScalarValue::String,
        'todatestring' => ScalarValue::String,
        'todatetimelocalstring' => ScalarValue::String,
        'todatetimestring' => ScalarValue::String,
        'todaydatetimestring' => ScalarValue::String,
        'toformatteddatestring' => ScalarValue::String,
        'toformatteddaydatestring' => ScalarValue::String,
        'toiso8601string' => ScalarValue::String,
        'toiso8601zulustring' => ScalarValue::String,
        'torfc1036string' => ScalarValue::String,
        'torfc1123string' => ScalarValue::String,
        'torfc2822string' => ScalarValue::String,
        'torfc3339string' => ScalarValue::String,
        'torfc7231string' => ScalarValue::String,
        'torfc850string' => ScalarValue::String,
        'torssstring' => ScalarValue::String,
        'totimestring' => ScalarValue::String,
        'tow3cstring' => ScalarValue::String,
        'gettimestamp' => ScalarValue::Integer,
        'gettimestampms' => ScalarValue::Integer,
        'unix' => ScalarValue::Integer,
    ];

    /**
     * Each property, as Carbon names it => the JSON of its value.
     */
    private const array PROPERTIES = [
        'timestamp' => ScalarValue::Integer,
        'year' => ScalarValue::Integer,
        'month' => ScalarValue::Integer,
        'day' => ScalarValue::Integer,
        'hour' => ScalarValue::Integer,
        'minute' => ScalarValue::Integer,
        'second' => ScalarValue::Integer,
        'dayOfWeek' => ScalarValue::Integer,
        'dayOfYear' => ScalarValue::Integer,
    ];

    /**
     * @param string $member the method or the property, as the code names it
     * @param bool $isCall whether the code calls it as a method
     *
     * @return ScalarValue|null the JSON it gives; null for one Nexus does not know, such as a
     *                          method that returns another date
     */
    public function json(string $member, bool $isCall): ?ScalarValue
    {
        return $isCall ? self::METHODS[strtolower($member)] ?? null : self::PROPERTIES[$member] ?? null;
    }

    /**
     * @return list<array{string, bool}> every member Nexus knows, each with whether it is a
     *                                   method, for a test to hold against Carbon
     */
    public static function known(): array
    {
        return [
            ...array_map(static fn(string $method): array => [$method, true], array_keys(self::METHODS)),
            ...array_map(static fn(string $property): array => [$property, false], array_keys(self::PROPERTIES)),
        ];
    }
}
