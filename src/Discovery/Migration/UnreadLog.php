<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration;

use Nexus\Graph\SourceLocation;

/**
 * Where the parsing of a migration first reported something it could not read since the parser
 * last asked, kept until it asks, so that the table the statement changes is marked as not
 * fully read.
 */
final class UnreadLog
{
    private ?SourceLocation $first = null;

    /**
     * Keeps the line, unless an earlier one is still kept.
     */
    public function note(SourceLocation $location): void
    {
        $this->first ??= $location;
    }

    /**
     * The first line noted since the last call, which this call forgets; null when none was.
     */
    public function take(): ?SourceLocation
    {
        $first = $this->first;
        $this->first = null;

        return $first;
    }
}
