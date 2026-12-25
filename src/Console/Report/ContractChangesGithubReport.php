<?php

declare(strict_types=1);

namespace Nexus\Console\Report;

use Nexus\Api\ContractChange;
use Nexus\Api\ContractChangeKind;
use Nexus\Api\ContractComparison;
use Nexus\Console\TerminalText;
use Nexus\Diagnostics\Diagnostic;
use Nexus\Diagnostics\Severity;
use Override;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The report of `contract:changes` for GitHub Actions: each change as an annotation on the
 * line that gives the field, an error where it breaks a client, a warning where Nexus cannot
 * tell, a notice otherwise; the warnings of both analyses; then the summary. A field that is
 * gone has no line in the code as it is, so its annotation names none, and its message
 * names where the base gave it.
 */
final readonly class ContractChangesGithubReport implements ContractChangesReport
{
    /**
     * @param GithubPaths $paths names the files from the directory Nexus runs in
     * @param ContractChangeWording $wording the words of the changes and of the summary
     */
    public function __construct(
        private GithubPaths $paths,
        private ContractChangeWording $wording,
    ) {}

    /**
     * Prints one workflow command a line, then the summary.
     */
    #[Override]
    public function render(ContractComparison $comparison, SymfonyStyle $io): void
    {
        $prefix = $this->paths->prefix($comparison->analysis->project->root);
        $lines = [
            ...self::warnings($comparison->analysis->diagnostics, ''),
            ...self::warnings($comparison->baseDiagnostics, "At {$comparison->base}, "),
            ...array_map(fn(ContractChange $change): string => $this->change($change, $comparison->base, $prefix), $comparison->changes),
            TerminalText::line($this->wording->summary($comparison)),
        ];

        foreach ($lines as $line) {
            $io->writeln($line, OutputInterface::OUTPUT_RAW);
        }
    }

    /**
     * @param list<Diagnostic> $diagnostics
     * @param string $where what goes before the source of each warning in its title
     *
     * @return list<string>
     */
    private static function warnings(array $diagnostics, string $where): array
    {
        return array_values(array_map(
            static fn(Diagnostic $warning): string => GithubCommand::warning(['title' => $where . $warning->source], $warning->message),
            array_filter($diagnostics, static fn(Diagnostic $diagnostic): bool => $diagnostic->severity === Severity::Warning),
        ));
    }

    private function change(ContractChange $change, string $base, string $prefix): string
    {
        $subject = $change->path === '' ? $change->resource : "{$change->resource} {$change->path}";
        $properties = [
            ...($change->location === null || $change->kind->removes() ? [] : ['file' => $prefix . $change->location->file, 'line' => $change->location->line]),
            'title' => "{$subject}: {$this->wording->change($change->kind)}",
        ];
        $message = $this->wording->sentence($change, $base);

        return match (true) {
            $change->kind->breaks() => GithubCommand::error($properties, $message),
            $change->kind === ContractChangeKind::Untold => GithubCommand::warning($properties, $message),
            default => GithubCommand::notice($properties, $message),
        };
    }
}
