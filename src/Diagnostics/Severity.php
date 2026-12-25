<?php

declare(strict_types=1);

namespace Nexus\Diagnostics;

/**
 * How much of the result a diagnostic puts in doubt: a warning means a whole part is missing,
 * such as a collector that could not run, and a notice that one construct was skipped.
 */
enum Severity: string
{
    case Warning = 'warning';
    case Notice = 'notice';

    /**
     * The place of the severity in a list of diagnostics: warnings, which limit the result
     * more, come first.
     */
    public function rank(): int
    {
        return match ($this) {
            self::Warning => 0,
            self::Notice => 1,
        };
    }
}
