<?php

declare(strict_types=1);

namespace Nexus\Console\Report;

use Nexus\Analysis\AnalysisResult;
use Nexus\Console\TerminalText;
use Nexus\Diagnostics\Diagnostic;
use Nexus\Diagnostics\Severity;
use Override;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The analysis for a person to read: the project, the counts of the graph, and the
 * diagnostics, the first 20 of them unless the command runs with -v.
 */
final readonly class TextReport implements Report
{
    private const int DIAGNOSTIC_LIMIT = 20;

    /**
     * Built from the version of Nexus the title shows.
     */
    public function __construct(
        private string $version,
    ) {}

    /**
     * Prints the report, ending with where the index was written and how long the analysis
     * took.
     */
    #[Override]
    public function render(AnalysisResult $result, string $indexPath, SymfonyStyle $io): void
    {
        $io->title("Nexus for Laravel {$this->version}");
        $io->definitionList(
            ['Project' => TerminalText::escape($result->project->root)],
            ['Laravel' => TerminalText::escape($result->project->laravelVersion ?? 'unknown')],
        );

        $summary = $result->summary();
        $io->table(['Graph', 'Count'], [
            ['Routes', $summary->routes],
            ['Actions', $summary->actions],
            ['Jobs', $summary->jobs],
            ['Listeners', $summary->listeners],
            ['Model uses', $summary->modelUses],
            ['Model writes', $summary->modelWrites],
            ['Models', $summary->models],
            ['Resources', $summary->resources],
            ['Resource models', $summary->resourceModels],
            ['Tables', $summary->tables],
            ['Columns', $summary->columns],
            ['Foreign keys', $summary->foreignKeys],
            ['Migrations', $summary->migrations],
        ]);

        $this->renderDiagnostics($result->diagnostics, $io);

        $io->success(sprintf('Index written to %s in %.2f s.', TerminalText::visible($indexPath), $result->durationSeconds));
    }

    /**
     * @param list<Diagnostic> $diagnostics
     */
    private function renderDiagnostics(array $diagnostics, SymfonyStyle $io): void
    {
        if ($diagnostics === []) {
            return;
        }

        $warnings = count(array_filter(
            $diagnostics,
            static fn(Diagnostic $diagnostic): bool => $diagnostic->severity === Severity::Warning,
        ));
        $io->section(sprintf(
            'Diagnostics: %s, %s',
            $this->counted($warnings, 'warning'),
            $this->counted(count($diagnostics) - $warnings, 'notice'),
        ));

        $shown = $io->isVerbose() ? $diagnostics : array_slice($diagnostics, 0, self::DIAGNOSTIC_LIMIT);
        $io->table(['Severity', 'Source', 'Location', 'Message'], array_map(
            static fn(Diagnostic $diagnostic): array => [
                $diagnostic->severity->value,
                TerminalText::escape($diagnostic->source),
                TerminalText::escape((string) $diagnostic->location),
                TerminalText::escape($diagnostic->message),
            ],
            $shown,
        ));

        $hidden = count($diagnostics) - count($shown);

        if ($hidden > 0) {
            $io->writeln(" … and {$hidden} more. Run with -v to see all of them.");
            $io->newLine();
        }
    }

    private function counted(int $count, string $noun): string
    {
        return $count === 1 ? "1 {$noun}" : "{$count} {$noun}s";
    }
}
