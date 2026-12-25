<?php

declare(strict_types=1);

namespace Nexus\Console\Report;

use Nexus\Api\ContractChange;
use Nexus\Api\ContractComparison;
use Override;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The report of `contract:changes` for tools: one JSON document with the project, the base,
 * each change, how many break a client, and the diagnostics of both analyses.
 */
final readonly class ContractChangesJsonReport implements ContractChangesReport
{
    /**
     * Prints the changes as one JSON document.
     */
    #[Override]
    public function render(ContractComparison $comparison, SymfonyStyle $io): void
    {
        $report = [
            'project' => $comparison->analysis->project->root,
            'laravel' => $comparison->analysis->project->laravelVersion,
            'base' => ['revision' => $comparison->base, 'commit' => $comparison->baseCommit],
            'changes' => array_map(self::change(...), $comparison->changes),
            'breaking' => count($comparison->breaking()),
            'diagnostics' => array_map(Json::diagnostic(...), $comparison->analysis->diagnostics),
            'base_diagnostics' => array_map(Json::diagnostic(...), $comparison->baseDiagnostics),
        ];

        $io->writeln(Json::encode($report), OutputInterface::OUTPUT_RAW);
    }

    /**
     * A change by its resource, its field (null for the resource itself), its kind, whether
     * it breaks a client, the JSON before and after as the text report says it, and where
     * the code gives the field.
     *
     * @return array<string, mixed>
     */
    private static function change(ContractChange $change): array
    {
        return [
            'resource' => $change->resource,
            'field' => $change->path === '' ? null : $change->path,
            'change' => $change->kind->value,
            'breaks' => $change->kind->breaks(),
            'before' => $change->before,
            'after' => $change->after,
            'location' => $change->location === null ? null : (string) $change->location,
        ];
    }
}
