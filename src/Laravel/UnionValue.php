<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Override;

/**
 * One of several values, as a condition, `??` or `match` picks one at runtime.
 */
final readonly class UnionValue implements FieldValue
{
    /**
     * @param list<FieldValue> $members two or more, none twice and none a union itself
     */
    private function __construct(
        public array $members,
    ) {}

    /**
     * The value that is one of the values, each taken once, the members of a union one by one:
     * a single value is itself, and a value Nexus cannot tell among them, or none at all,
     * leaves one Nexus cannot tell.
     */
    public static function of(FieldValue ...$values): FieldValue
    {
        $members = [];

        foreach ($values as $value) {
            foreach ($value instanceof self ? $value->members : [$value] as $member) {
                $members[$member->key()] = $member;
            }
        }

        $members = array_values($members);

        return match (true) {
            $members === [] || array_any($members, static fn(FieldValue $member): bool => $member instanceof UnknownValue) => new UnknownValue(),
            count($members) === 1 => $members[0],
            default => new self($members),
        };
    }

    /**
     * The members, as in `string | null`.
     */
    #[Override]
    public function key(): string
    {
        return implode(' | ', array_map(static fn(FieldValue $member): string => $member->key(), $this->members));
    }
}
