<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\KnownValues;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr\Array_;

/**
 * A property in which a model lists attributes, and how it lists them: `$fillable` as the
 * values of an array, `$attributes` as its keys. The value is the name of the property.
 */
enum AttributeProperty: string
{
    case Fillable = 'fillable';
    case Defaults = 'attributes';

    /**
     * How the property lists its attributes, as a doubt names what Nexus reads.
     */
    public function form(): string
    {
        return match ($this) {
            self::Fillable => 'an array of strings',
            self::Defaults => 'an array with string keys',
        };
    }

    /**
     * The attributes one entry of an array lists, those of an array it spreads included.
     *
     * @return list<string>|null null when Nexus cannot read one
     */
    public function names(ArrayItem $item, KnownValues $values): ?array
    {
        return match ($this) {
            self::Fillable => $item->unpack ? $values->strings($item->value) : self::one($values->string($item->value)),
            self::Defaults => $item->unpack ? self::keys($values, $item) : self::one($item->key === null ? null : $values->string($item->key)),
        };
    }

    /**
     * @return list<string>|null
     */
    private static function one(?string $name): ?array
    {
        return $name === null ? null : [$name];
    }

    /**
     * @return list<string>|null the keys of the array the entry spreads, null when one is not
     *                           a string Nexus can read
     */
    private static function keys(KnownValues $values, ArrayItem $item): ?array
    {
        $spread = $values->resolve($item->value);
        $entries = $spread instanceof Array_ ? $values->entries($spread) : null;
        $keys = $entries === null ? [] : array_keys($entries);

        return $entries !== null && array_all($keys, static fn(int|string $key): bool => is_string($key)) ? array_map(strval(...), $keys) : null;
    }
}
