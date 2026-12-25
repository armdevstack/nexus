<?php

declare(strict_types=1);

namespace Nexus\Laravel;

/**
 * The methods of `ConditionallyLoadsAttributes` that give a resource's field its value only
 * when a condition holds, and otherwise the default they are given or, given none, a
 * `MissingValue`, which leaves the field out of the JSON. The value is the name, lowercase.
 */
enum ConditionalMethod: string
{
    case When = 'when';
    case Unless = 'unless';
    case WhenHas = 'whenhas';
    case WhenNull = 'whennull';
    case WhenNotNull = 'whennotnull';
    case WhenAppended = 'whenappended';
    case WhenLoaded = 'whenloaded';
    case WhenCounted = 'whencounted';
    case WhenAggregated = 'whenaggregated';
    case WhenExistsLoaded = 'whenexistsloaded';
    case WhenPivotLoaded = 'whenpivotloaded';
    case WhenPivotLoadedAs = 'whenpivotloadedas';
    case Transform = 'transform';

    /**
     * The first parameter, which names what the method looks at: the attribute of
     * `whenHas()` and `whenAppended()`, the relation of `whenLoaded()` and the methods that
     * load an aggregate of one.
     *
     * @return array{int, string} its position and its name
     */
    public function subjectParameter(): array
    {
        return match ($this) {
            self::WhenHas, self::WhenAppended => [0, 'attribute'],
            self::WhenLoaded, self::WhenCounted, self::WhenAggregated, self::WhenExistsLoaded => [0, 'relationship'],
            self::WhenPivotLoaded => [0, 'table'],
            self::WhenPivotLoadedAs => [0, 'accessor'],
            self::When, self::Unless => [0, 'condition'],
            self::WhenNull, self::WhenNotNull, self::Transform => [0, 'value'],
        };
    }

    /**
     * The parameter that takes the value, which `value()` calls when it is a closure; the
     * callback of `transform()`.
     *
     * @return array{int, string} its position and its name
     */
    public function valueParameter(): array
    {
        return match ($this) {
            self::WhenNull, self::WhenNotNull => [0, 'value'],
            self::Transform => [1, 'callback'],
            self::WhenPivotLoadedAs => [2, 'value'],
            self::WhenAggregated => [3, 'value'],
            default => [1, 'value'],
        };
    }

    /**
     * The parameter that takes the default, which is given where the condition fails.
     *
     * @return array{int, string} its position and its name
     */
    public function defaultParameter(): array
    {
        return match ($this) {
            self::WhenNull, self::WhenNotNull => [1, 'default'],
            self::WhenPivotLoadedAs => [3, 'default'],
            self::WhenAggregated => [4, 'default'],
            default => [2, 'default'],
        };
    }
}
