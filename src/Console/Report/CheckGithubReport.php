<?php

declare(strict_types=1);

namespace Nexus\Console\Report;

use Nexus\Check\BaselineEntry;
use Nexus\Check\CheckResult;
use Nexus\Check\Finding;
use Nexus\Diagnostics\Diagnostic;
use Nexus\Diagnostics\Severity;
use Override;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The findings as GitHub Actions workflow commands, which put each on its line of the pull
 * request: a finding is an error; what the analysis could not collect is a warning; a column
 * the checks could not check, and what the analysis could not read, are notices; a finding the
 * baseline accepts that is gone is a notice, or an error when it fails the run. Files are
 * named from the directory Nexus runs in, which in a workflow is the root of the repository.
 * The summary ends the output.
 */
final readonly class CheckGithubReport implements CheckReport
{
    /**
     * @param GithubPaths $paths names the files from the directory Nexus runs in
     * @param CheckWording $wording the words of the summary
     */
    public function __construct(
        private GithubPaths $paths,
        private CheckWording $wording,
    ) {}

    /**
     * Prints one workflow command a line, then the summary.
     */
    #[Override]
    public function render(CheckResult $result, SymfonyStyle $io): void
    {
        $prefix = $this->paths->prefix($result->analysis->project->root);
        $lines = [
            ...array_map(
                static fn(Diagnostic $warning): string => GithubCommand::warning(['title' => $warning->source], $warning->message),
                array_values(array_filter($result->diagnostics(), static fn(Diagnostic $diagnostic): bool => $diagnostic->severity === Severity::Warning)),
            ),
            ...array_map(fn(Finding $finding): string => $this->finding($finding, $prefix), $result->findings),
            ...array_map(fn(BaselineEntry $entry): string => $this->resolved($entry, $result->failsOnResolved, $prefix), $result->resolved),
            ...array_map(fn(Diagnostic $diagnostic): string => $this->notice($diagnostic, 'not checked', $prefix), $result->checkDiagnostics()),
            ...array_map(
                fn(Diagnostic $diagnostic): string => $this->notice($diagnostic, 'not read', $prefix),
                array_values(array_filter($result->analysis->diagnostics, static fn(Diagnostic $diagnostic): bool => $diagnostic->severity === Severity::Notice)),
            ),
            $this->wording->summary($result),
        ];

        foreach ($lines as $line) {
            $io->writeln($line, OutputInterface::OUTPUT_RAW);
        }
    }

    private function finding(Finding $finding, string $prefix): string
    {
        $evidence = $finding->evidence === null ? '' : "\nBecause of {$prefix}{$finding->evidence}";

        return GithubCommand::error(
            ['file' => $prefix . $finding->location->file, 'line' => $finding->location->line, 'title' => $finding->check],
            $finding->message . $evidence,
        );
    }

    /**
     * A finding of the baseline the checks no longer find, on its file: the baseline knows no
     * line.
     */
    private function resolved(BaselineEntry $entry, bool $fails, string $prefix): string
    {
        $properties = ['file' => $prefix . $entry->file, 'title' => "{$entry->check}: resolved since the baseline"];
        $times = $entry->count === 1 ? '' : " ({$entry->count} times)";
        $message = "{$entry->subject}{$times} is no longer found. {$this->wording->resolved()}";

        return $fails ? GithubCommand::error($properties, $message) : GithubCommand::notice($properties, $message);
    }

    /**
     * @param string $what what the diagnostic says of its place, such as "not checked"
     */
    private function notice(Diagnostic $diagnostic, string $what, string $prefix): string
    {
        $properties = $diagnostic->location === null
            ? ['title' => "{$diagnostic->source}: {$what}"]
            : ['file' => $prefix . $diagnostic->location->file, 'line' => $diagnostic->location->line, 'title' => "{$diagnostic->source}: {$what}"];

        return GithubCommand::notice($properties, $diagnostic->message);
    }
}
