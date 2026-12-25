<?php

declare(strict_types=1);

namespace Nexus\Console\Report;

use Nexus\Api\ContractChange;
use Nexus\Api\ContractComparison;
use Nexus\Console\TerminalText;
use Override;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The report of `contract:changes` for people: the project and the base, the warnings of
 * both analyses, a section for each resource that changed with a table of its fields that
 * did, and a summary, an error when a change breaks a client.
 */
final readonly class ContractChangesTextReport implements ContractChangesReport
{
    /**
     * As many characters of the base commit as the report shows, enough to tell it apart.
     */
    private const int SHORT_COMMIT = 12;

    /**
     * @param string $version the version of Nexus the title shows
     * @param ContractChangeWording $wording the words of the changes and of the summary
     */
    public function __construct(
        private string $version,
        private ContractChangeWording $wording,
    ) {}

    /**
     * Prints the report, ending with how many changes break a client.
     */
    #[Override]
    public function render(ContractComparison $comparison, SymfonyStyle $io): void
    {
        $io->title("Nexus for Laravel {$this->version}");
        $io->definitionList(
            ['Project' => TerminalText::escape($comparison->analysis->project->root)],
            ['Laravel' => TerminalText::escape($comparison->analysis->project->laravelVersion ?? 'unknown')],
            ['Base' => TerminalText::line("{$comparison->base}, at commit " . substr($comparison->baseCommit, 0, self::SHORT_COMMIT))],
        );

        foreach ($this->warnings($comparison) as $warning) {
            $io->warning($warning);
        }

        foreach (self::byResource($comparison->changes) as $resource => $changes) {
            $this->renderResource($resource, $changes, $comparison->base, $io);
        }

        $summary = TerminalText::line($this->wording->summary($comparison));

        if ($comparison->breaking() === []) {
            $io->success($summary);

            return;
        }

        $io->error($summary);
    }

    /**
     * The warnings of the analysis of the project, then those of the analysis of the base.
     *
     * @return list<string>
     */
    private function warnings(ContractComparison $comparison): array
    {
        $atBase = TerminalText::line("At {$comparison->base}, ");

        return [
            ...AnalysisWarnings::lines($comparison->analysis->diagnostics),
            ...array_map(static fn(string $warning): string => $atBase . $warning, AnalysisWarnings::lines($comparison->baseDiagnostics)),
        ];
    }

    /**
     * @param list<ContractChange> $changes
     *
     * @return array<string, list<ContractChange>> the changes of each resource, in order
     */
    private static function byResource(array $changes): array
    {
        $resources = [];

        foreach ($changes as $change) {
            $resources[$change->resource][] = $change;
        }

        return $resources;
    }

    /**
     * A section of the resource: a sentence where the resource itself came or went, and a
     * table of the fields that changed.
     *
     * @param list<ContractChange> $changes
     */
    private function renderResource(string $resource, array $changes, string $base, SymfonyStyle $io): void
    {
        $io->section(TerminalText::line($resource));
        $fields = [];

        foreach ($changes as $change) {
            if ($change->path !== '') {
                $fields[] = $change;

                continue;
            }

            $io->text(TerminalText::line($this->wording->sentence($change, $base)));
        }

        if ($fields !== []) {
            $io->table(['Field', 'Change', 'Breaks', 'Before', 'After'], array_map(fn(ContractChange $change): array => [
                TerminalText::line($change->path),
                $this->wording->change($change->kind),
                $this->wording->breaks($change->kind),
                TerminalText::line($change->before ?? ''),
                TerminalText::line($change->after ?? ''),
            ], $fields));
        }
    }
}
