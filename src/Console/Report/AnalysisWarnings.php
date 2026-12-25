<?php

declare(strict_types=1);

namespace Nexus\Console\Report;

use Nexus\Console\TerminalText;
use Nexus\Diagnostics\Diagnostic;
use Nexus\Diagnostics\Severity;

/**
 * The warnings of an analysis, which limit what every report of it can tell, as the reports of
 * the contract print them apart from its notices.
 */
final class AnalysisWarnings
{
    /**
     * Each warning as its source and message on one line.
     *
     * @param list<Diagnostic> $diagnostics
     *
     * @return list<string>
     */
    public static function lines(array $diagnostics): array
    {
        return array_values(array_map(
            static fn(Diagnostic $warning): string => TerminalText::line("{$warning->source}: {$warning->message}"),
            array_filter($diagnostics, static fn(Diagnostic $diagnostic): bool => $diagnostic->severity === Severity::Warning),
        ));
    }
}
