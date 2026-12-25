<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Override;

/**
 * A value the source does not tell, such as what a method returns.
 */
final readonly class UnknownValue implements FieldValue
{
    /**
     * The word `unknown`.
     */
    #[Override]
    public function key(): string
    {
        return 'unknown';
    }
}
