<?php

declare(strict_types=1);

namespace Nexus\Console\Report;

use Nexus\Check\BaselineEntry;
use Nexus\Check\CheckResult;
use Nexus\Check\Finding;
use Nexus\Graph\NodeKind;
use Override;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The findings as JSON for a machine to read: the project, the counts, every finding, the
 * findings of the baseline no longer found, and every diagnostic. The same project gives the
 * same JSON byte for byte; timings are left out.
 */
final readonly class CheckJsonReport implements CheckReport
{
    /**
     * Prints the result as one JSON document.
     */
    #[Override]
    public function render(CheckResult $result, SymfonyStyle $io): void
    {
        $report = [
            'project' => $result->analysis->project->root,
            'laravel' => $result->analysis->project->laravelVersion,
            'summary' => [
                'models' => $result->analysis->graph->countNodes(NodeKind::Model),
                'resources' => $result->analysis->graph->countNodes(NodeKind::Resource),
                'findings' => count($result->findings),
                'accepted' => $result->accepted,
            ],
            'findings' => array_map($this->finding(...), $result->findings),
            'resolved' => array_map($this->resolved(...), $result->resolved),
            'diagnostics' => array_map(Json::diagnostic(...), $result->diagnostics()),
        ];

        $io->writeln(Json::encode($report), OutputInterface::OUTPUT_RAW);
    }

    /**
     * @return array<string, mixed>
     */
    private function finding(Finding $finding): array
    {
        return [
            'check' => $finding->check,
            'subject' => $finding->subject,
            'location' => (string) $finding->location,
            'evidence' => $finding->evidence === null ? null : (string) $finding->evidence,
            'message' => $finding->message,
        ];
    }

    /**
     * @return array<string, string|int>
     */
    private function resolved(BaselineEntry $entry): array
    {
        return [
            'check' => $entry->check,
            'file' => $entry->file,
            'subject' => $entry->subject,
            'count' => $entry->count,
        ];
    }
}
