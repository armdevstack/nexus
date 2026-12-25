<?php

declare(strict_types=1);

namespace Nexus\Console\Report;

use Nexus\Check\BaselineEntry;
use Nexus\Check\CheckResult;
use Nexus\Check\Finding;
use Nexus\Console\TerminalText;
use Nexus\Diagnostics\Diagnostic;
use Nexus\Diagnostics\Severity;
use Override;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The findings for a person to read: each under the check that found it, with where to fix it
 * and the line that makes it a problem, then the findings of the baseline no longer found, and
 * what the checks and the analysis could not read. Text from the project is printed on one
 * line ({@see TerminalText::line()}).
 */
final readonly class CheckTextReport implements CheckReport
{
    /**
     * Built from the version of Nexus the title shows, and the words the summary and the
     * resolved findings take.
     */
    public function __construct(
        private string $version,
        private CheckWording $wording,
    ) {}

    /**
     * Prints the report, ending with the number of findings, those the baseline accepts, those
     * it accepts that are gone when they fail the run, and how long the analysis and the
     * checks took.
     */
    #[Override]
    public function render(CheckResult $result, SymfonyStyle $io): void
    {
        $project = $result->analysis->project;
        $io->title("Nexus for Laravel {$this->version}");
        $io->definitionList(
            ['Project' => TerminalText::escape($project->root)],
            ['Laravel' => TerminalText::escape($project->laravelVersion ?? 'unknown')],
        );

        $this->renderWarnings($result, $io);

        foreach ($this->byCheck($result->findings) as $check => $findings) {
            $this->renderFindings($check, $findings, $io);
        }

        $this->renderResolved($result->resolved, $io);
        $this->renderDiagnostics('Not checked', $result->checkDiagnostics(), $io);
        $this->renderDiagnostics('Not read', $this->notices($result->analysis->diagnostics), $io);

        $summary = $this->wording->summary($result);
        $result->failed() ? $io->error($summary) : $io->success($summary);
    }

    /**
     * What the analysis could not collect limits what the checks can find.
     */
    private function renderWarnings(CheckResult $result, SymfonyStyle $io): void
    {
        $warnings = array_filter(
            $result->diagnostics(),
            static fn(Diagnostic $diagnostic): bool => $diagnostic->severity === Severity::Warning,
        );

        foreach ($warnings as $warning) {
            $io->warning(TerminalText::visibleLine("{$warning->source}: {$warning->message}"));
        }
    }

    /**
     * @param list<Finding> $findings
     *
     * @return array<string, list<Finding>> by the name of the check, sorted
     */
    private function byCheck(array $findings): array
    {
        $byCheck = [];

        foreach ($findings as $finding) {
            $byCheck[$finding->check][] = $finding;
        }

        ksort($byCheck, SORT_STRING);

        return $byCheck;
    }

    /**
     * @param list<Finding> $findings
     */
    private function renderFindings(string $check, array $findings, SymfonyStyle $io): void
    {
        $io->section(TerminalText::line($check));

        foreach ($findings as $finding) {
            $io->writeln(' <comment>' . TerminalText::line((string) $finding->location) . '</comment>');
            $io->writeln('   ' . TerminalText::line($finding->message));

            if ($finding->evidence !== null) {
                $io->writeln('   Because of ' . TerminalText::line((string) $finding->evidence));
            }

            $io->newLine();
        }
    }

    /**
     * The findings the baseline accepts that the checks no longer found, mostly because the
     * code was fixed: the baseline still accepts them until it is generated again.
     *
     * @param list<BaselineEntry> $resolved
     */
    private function renderResolved(array $resolved, SymfonyStyle $io): void
    {
        if ($resolved === []) {
            return;
        }

        $io->section('Resolved since the baseline');
        $io->listing(array_map(
            static fn(BaselineEntry $entry): string => TerminalText::line("{$entry->check} {$entry->file} {$entry->subject}")
                . ($entry->count === 1 ? '' : " ({$entry->count} times)"),
            $resolved,
        ));
        $io->text($this->wording->resolved());
    }

    /**
     * The notices of the analysis: what it could not read, such as a file that does not parse
     * or a model whose table no migration creates, which the checks then cannot check either.
     *
     * @param list<Diagnostic> $diagnostics
     *
     * @return list<Diagnostic>
     */
    private function notices(array $diagnostics): array
    {
        return array_values(array_filter(
            $diagnostics,
            static fn(Diagnostic $diagnostic): bool => $diagnostic->severity === Severity::Notice,
        ));
    }

    /**
     * @param list<Diagnostic> $diagnostics each listed with the check or the collector that
     *                                      could not read it
     */
    private function renderDiagnostics(string $title, array $diagnostics, SymfonyStyle $io): void
    {
        if ($diagnostics === []) {
            return;
        }

        $io->section($title);
        $io->listing(array_map(
            static fn(Diagnostic $diagnostic): string => TerminalText::line(implode(' ', array_filter(
                [$diagnostic->source, (string) $diagnostic->location, $diagnostic->message],
                static fn(string $part): bool => $part !== '',
            ))),
            $diagnostics,
        ));
    }
}
