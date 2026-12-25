<?php

declare(strict_types=1);

namespace Nexus\Diagnostics;

use Nexus\Graph\SourceLocation;

/**
 * Why Nexus cannot tell something from the source, and where that is decided: a value it
 * cannot read, a method that may change what Eloquent does, a migration it could not replay.
 * A reader gives one instead of guessing, and a check turns it into a notice.
 */
final readonly class Doubt
{
    /**
     * @param string $reason a sentence that says what Nexus cannot tell and why
     * @param SourceLocation|null $location the line that decides it, null when none does
     */
    public function __construct(
        public string $reason,
        public ?SourceLocation $location = null,
    ) {}
}
