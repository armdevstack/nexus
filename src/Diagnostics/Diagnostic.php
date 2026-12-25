<?php

declare(strict_types=1);

namespace Nexus\Diagnostics;

use Nexus\Graph\SourceLocation;

/**
 * A problem found while analysing, kept as part of the result instead of stopping it: it marks
 * where the graph, the impact or the tests to run may be incomplete.
 */
final readonly class Diagnostic
{
    /**
     * @param string $source the collector or the step that found it, such as `migrations` or
     *                       `coverage`
     * @param SourceLocation|null $location the line it is about, when there is one
     */
    public function __construct(
        public Severity $severity,
        public string $source,
        public string $message,
        public ?SourceLocation $location = null,
    ) {}

    /**
     * Orders diagnostics: warnings first, then by source, file, line number and message. Two
     * diagnostics with the same key are the same problem, which {@see Diagnostics} reports once.
     */
    public function sortKey(): string
    {
        return implode("\0", [
            $this->severity->rank(),
            $this->source,
            $this->location->file ?? '',
            // Padded, so that line 9 sorts before line 10.
            $this->location === null ? '' : sprintf('%010d', $this->location->line),
            $this->message,
        ]);
    }
}
