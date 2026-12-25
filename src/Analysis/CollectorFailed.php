<?php

declare(strict_types=1);

namespace Nexus\Analysis;

use Nexus\NexusException;

/**
 * A collector cannot collect its area at all, for example because artisan does not boot. The
 * analyzer reports it as a warning and runs the other collectors.
 */
final class CollectorFailed extends NexusException
{
    /**
     * Fails the whole area for the reason given, a sentence that becomes the message of the
     * warning.
     */
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
