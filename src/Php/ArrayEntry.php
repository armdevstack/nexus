<?php

declare(strict_types=1);

namespace Nexus\Php;

use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr\Array_;

/**
 * One step that puts an element into an array a function returns: an entry of an array as
 * written, `'key' => $value`, or a statement that sets an element, `$data['key'] = $value;`.
 */
final readonly class ArrayEntry
{
    /**
     * @param ArrayItem $item the key and the value, as an array written in the source holds
     *                        them, also for an element a statement sets, at its line
     * @param bool $always whether every run that returns the array takes the step; false for
     *                     a statement inside a condition, a loop or a `try`
     */
    public function __construct(
        public ArrayItem $item,
        public bool $always = true,
    ) {}

    /**
     * @return list<self> the entries of an array as written, each of which every run takes
     */
    public static function of(Array_ $array): array
    {
        return array_map(static fn(ArrayItem $item): self => new self($item), array_values($array->items));
    }
}
