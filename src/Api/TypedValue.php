<?php

declare(strict_types=1);

namespace Nexus\Api;

use Nexus\Diagnostics\Doubt;
use Nexus\Laravel\FieldValue;
use Nexus\Laravel\UnionValue;

/**
 * The JSON a value gives, as far as Nexus can tell, and why it cannot tell more.
 */
final readonly class TypedValue
{
    /**
     * @param FieldValue $value the JSON, which may be a union or a value Nexus cannot tell
     * @param list<Doubt> $doubts why Nexus cannot tell the JSON more closely, each once; none
     *                            when the source settles it
     */
    public function __construct(
        public FieldValue $value,
        public array $doubts = [],
    ) {}

    /**
     * This value, with the doubts too.
     */
    public function withDoubts(Doubt ...$doubts): self
    {
        return new self($this->value, self::distinct([...$this->doubts, ...array_values($doubts)]));
    }

    /**
     * The value that is one of the values, as {@see UnionValue::of()} joins them, with the
     * doubts of each.
     */
    public static function either(self ...$values): self
    {
        return new self(
            UnionValue::of(...array_map(static fn(self $value): FieldValue => $value->value, array_values($values))),
            self::distinct(array_merge(...array_map(static fn(self $value): array => $value->doubts, array_values($values)))),
        );
    }

    /**
     * @param list<Doubt> $doubts
     *
     * @return list<Doubt> each doubt once, by its reason and location, in the order given
     */
    private static function distinct(array $doubts): array
    {
        $distinct = [];

        foreach ($doubts as $doubt) {
            $distinct["{$doubt->location}: {$doubt->reason}"] ??= $doubt;
        }

        return array_values($distinct);
    }
}
