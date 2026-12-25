<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\KnownValues;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\Int_;

/**
 * Turns the value of an entry of a model's casts into the cast Eloquent keeps, as
 * HasAttributes::ensureCastsAreStringValues() leaves it: a string, such as `'decimal:2'` or
 * `MoneyCast::class . ':USD'`, an array as its first element followed by `:` and the others
 * joined by `,`, or the class of a factory of Laravel's casts, such as
 * `AsCollection::of(Tag::class)`. Each string comes from KnownValues, within its steps, so a
 * constant that names itself ends there.
 */
final readonly class CastValues
{
    /**
     * The namespace of Laravel's cast classes, whose static factories, such as
     * AsCollection::of(), return their own class followed by arguments.
     */
    private const string LARAVEL_CASTS = 'illuminate\database\eloquent\casts\\';

    /**
     * The cast as ensureCastsAreStringValues() leaves it.
     *
     * @return string|null null for a value the source does not spell out
     */
    public function of(Expr $value, KnownValues $values): ?string
    {
        $value = $values->resolve($value);

        return match (true) {
            $value instanceof Array_ => $this->castWithArguments($value, $values),
            $value instanceof StaticCall => $this->factoryCast($value),
            default => $values->string($value),
        };
    }

    /**
     * @return string|null the cast and its arguments, each a string, an integer or a class
     *                     the source spells out; null when one is not
     */
    private function castWithArguments(Array_ $array, KnownValues $values): ?string
    {
        if (array_any($array->items, static fn(ArrayItem $item): bool => $item->key !== null || $item->unpack)) {
            return null;
        }

        $parts = array_map(fn(ArrayItem $item): ?string => $this->part($item->value, $values), $array->items);

        if ($parts === [] || in_array(null, $parts, true)) {
            return null;
        }

        $cast = array_shift($parts);

        return $parts === [] ? $cast : $cast . ':' . implode(',', $parts);
    }

    private function part(Expr $value, KnownValues $values): ?string
    {
        $value = $values->resolve($value);

        return $value instanceof Int_ ? (string) $value->value : $values->string($value);
    }

    /**
     * @return string|null the class of a static factory of Laravel's casts, such as
     *                     `AsCollection::of(Tag::class)`; null for any other static call
     */
    private function factoryCast(StaticCall $call): ?string
    {
        if (! $call->class instanceof Name || $call->class->isSpecialClassName()) {
            return null;
        }

        return str_starts_with($call->class->toLowerString(), self::LARAVEL_CASTS) ? $call->class->toString() : null;
    }
}
