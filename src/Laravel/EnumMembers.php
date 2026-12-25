<?php

declare(strict_types=1);

namespace Nexus\Laravel;

/**
 * Tells the JSON the properties PHP gives each case of an enum hold: `name`, a string, and
 * `value`, of the type that backs the enum.
 */
final readonly class EnumMembers
{
    private const string VALUE = 'value';

    private const string NAME = 'name';

    /**
     * @param string $member the property, as written: PHP tells its case apart
     * @param string|null $backing the type of the values of the enum, `int` or `string`; null
     *                             for a pure enum, whose cases have no value
     *
     * @return ScalarValue|null the JSON of the property, never null; null for one a case of
     *                          the enum does not have
     */
    public function json(string $member, ?string $backing): ?ScalarValue
    {
        return match (true) {
            $member === self::NAME => ScalarValue::String,
            $member === self::VALUE && $backing !== null => $backing === 'int' ? ScalarValue::Integer : ScalarValue::String,
            default => null,
        };
    }
}
