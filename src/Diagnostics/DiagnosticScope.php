<?php

declare(strict_types=1);

namespace Nexus\Diagnostics;

use Nexus\Graph\SourceLocation;

/**
 * Records the diagnostics of one source, such as the `migrations` collector, so the code that
 * finds a problem need not name the source each time.
 */
final readonly class DiagnosticScope
{
    /**
     * @param Diagnostics $diagnostics the diagnostics of the analysis, which the scope adds to
     * @param string $source the collector or the step every diagnostic of the scope comes from
     */
    public function __construct(
        private Diagnostics $diagnostics,
        public string $source,
    ) {}

    /**
     * Records that a whole part of the result is missing, such as the schema changes after the
     * point where Nexus stopped reading a migration.
     */
    public function warning(string $message, ?SourceLocation $location = null): void
    {
        $this->diagnostics->warning($this->source, $message, $location);
    }

    /**
     * Records that one construct was skipped, such as a column whose name is computed at
     * runtime.
     */
    public function notice(string $message, ?SourceLocation $location = null): void
    {
        $this->diagnostics->notice($this->source, $message, $location);
    }

    /**
     * Records that a check could not check a subject, such as a column, and why, at the line
     * the doubt names.
     *
     * @param string $subject what is not checked, such as `posts.summary`
     * @param string|null $in the class it is not checked in, when that is not the model
     */
    public function notChecked(string $subject, Doubt $doubt, ?string $in = null): void
    {
        $this->notice($subject . ' is not checked' . ($in === null ? '' : " in {$in}") . ". {$doubt->reason}", $doubt->location);
    }
}
