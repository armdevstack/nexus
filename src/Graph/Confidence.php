<?php

declare(strict_types=1);

namespace Nexus\Graph;

/**
 * How sure Nexus is of a relation, an impact path or a selected test: `certain` when the code
 * or the change states it directly, `inferred` when it follows a Laravel convention or goes
 * through calls to other objects, `observed` when a coverage report shows a test running the
 * code.
 */
enum Confidence: string
{
    case Certain = 'certain';
    case Inferred = 'inferred';
    case Observed = 'observed';

    /**
     * @return self the weaker of the two, for a relation that rests on both
     */
    public function and(self $other): self
    {
        return $this->strength() <= $other->strength() ? $this : $other;
    }

    /**
     * Whether a path or a selected test this sure wins over one as sure as the other: certain
     * and observed weigh the same, and both outweigh inferred.
     */
    public function isStrongerThan(self $other): bool
    {
        return $this->strength() > $other->strength();
    }

    private function strength(): int
    {
        return match ($this) {
            self::Certain, self::Observed => 2,
            self::Inferred => 1,
        };
    }
}
