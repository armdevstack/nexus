<?php

declare(strict_types=1);

namespace Nexus\Laravel;

/**
 * The methods of `ConditionallyLoadsAttributes` whose `MergeValue`, an element without a key,
 * `filter()` merges into the array around it: `merge()` always, `mergeWhen()` and
 * `mergeUnless()` only when a condition holds, and `attributes()` with the attributes it
 * names. The value is the name, lowercase.
 */
enum MergeMethod: string
{
    case Merge = 'merge';
    case MergeWhen = 'mergewhen';
    case MergeUnless = 'mergeunless';
    case Attributes = 'attributes';

    /**
     * The parameter that takes the array to merge, which `value()` calls when it is a
     * closure; the names of the attributes of `attributes()`.
     *
     * @return array{int, string} its position and its name
     */
    public function valueParameter(): array
    {
        return match ($this) {
            self::Merge => [0, 'value'],
            self::Attributes => [0, 'attributes'],
            self::MergeWhen, self::MergeUnless => [1, 'value'],
        };
    }

    /**
     * The parameter that takes the array to merge where the condition fails; null for a
     * method that has no condition.
     *
     * @return array{int, string}|null its position and its name
     */
    public function defaultParameter(): ?array
    {
        return match ($this) {
            self::MergeWhen, self::MergeUnless => [2, 'default'],
            self::Merge, self::Attributes => null,
        };
    }
}
