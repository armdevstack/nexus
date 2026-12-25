<?php

declare(strict_types=1);

namespace Nexus\Console\Report;

use Nexus\Analysis\AnalysisResult;
use Nexus\Diagnostics\Diagnostic;
use Nexus\Diagnostics\Severity;
use Nexus\Rules\RulesResult;
use Nexus\Rules\Violation;
use Override;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The routes that break a rule as GitHub Actions workflow commands, which put each on the line
 * of its action in a pull request: a violation is an error, a warning of the analysis a
 * warning, and what kept a rule from holding every route a notice. The summary ends the
 * output.
 */
final readonly class RulesGithubReport implements RulesReport
{
    /**
     * @param GithubPaths $paths names the files from the directory Nexus runs in
     * @param RulesWording $wording the words the reports share
     */
    public function __construct(
        private GithubPaths $paths,
        private RulesWording $wording,
    ) {}

    /**
     * Prints one workflow command a line, then the summary.
     */
    #[Override]
    public function render(AnalysisResult $analysis, RulesResult $result, SymfonyStyle $io): void
    {
        $prefix = $this->paths->prefix($analysis->project->root);
        $lines = [
            ...array_map(
                static fn(Diagnostic $warning): string => GithubCommand::warning(['title' => $warning->source], $warning->message),
                array_values(array_filter($analysis->diagnostics, static fn(Diagnostic $diagnostic): bool => $diagnostic->severity === Severity::Warning)),
            ),
            ...array_map(fn(Violation $violation): string => $this->violation($violation, $prefix), $result->violations),
            ...array_map(static fn(string $note): string => GithubCommand::notice(['title' => 'rules: not checked'], $note), $result->notes),
            $this->wording->summary($result),
        ];

        foreach ($lines as $line) {
            $io->writeln($line, OutputInterface::OUTPUT_RAW);
        }
    }

    /**
     * The violation on the line of the action of its route, or on no line for a route whose
     * action Nexus does not read.
     */
    private function violation(Violation $violation, string $prefix): string
    {
        $location = $violation->action?->location;
        $because = $this->wording->because($violation);
        $properties = $location === null
            ? ['title' => $violation->rule->name]
            : ['file' => $prefix . $location->file, 'line' => $location->line, 'title' => $violation->rule->name];

        return GithubCommand::error($properties, $violation->message() . ($because === '' ? '' : "\nIt {$because}."));
    }
}
