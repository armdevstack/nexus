<?php

declare(strict_types=1);

namespace Nexus\Console\Report;

use Nexus\Impact\Affected;
use Nexus\Impact\CodeChange;
use Nexus\Impact\ConfigChange;
use Nexus\Impact\ImpactResult;
use Nexus\Impact\NodeChange;
use Nexus\Impact\SelectedTest;
use Nexus\Impact\TestSelection;
use Nexus\Impact\ViewChange;
use Override;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The impact as JSON: the changes as Nexus placed them, every affected node with its
 * confidence, evidence and path, the tests to run when a coverage report was given, and the
 * diagnostics.
 */
final readonly class ImpactJsonReport implements ImpactReport
{
    /**
     * Prints the whole result as one JSON document, in which `tests` is null when no coverage
     * report was given.
     */
    #[Override]
    public function render(ImpactResult $result, SymfonyStyle $io): void
    {
        $project = $result->analysis->project;
        $summary = [];

        foreach (ImpactResult::KINDS as $kind) {
            $summary["{$kind->value}s"] = count($result->affected($kind));
        }

        $report = [
            'project' => $project->root,
            'laravel' => $project->laravelVersion,
            'base' => $result->base,
            'summary' => $summary,
            'changes' => [
                'code' => array_map($this->codeChange(...), $result->changes->code),
                'nodes' => array_map($this->nodeChange(...), $result->changes->nodes),
                'config' => array_map($this->configChange(...), $result->changes->config),
                'views' => array_map($this->viewChange(...), $result->changes->views),
                'not_traced' => $result->changes->unplaced,
                'cosmetic' => $result->changes->cosmetic,
            ],
            'affected' => array_map($this->affected(...), $result->affected),
            'tests' => $result->tests === null ? null : $this->tests($result->tests),
            'diagnostics' => array_map(Json::diagnostic(...), $result->diagnostics()),
        ];

        $io->writeln(Json::encode($report), OutputInterface::OUTPUT_RAW);
    }

    /**
     * @return array<string, mixed>
     */
    private function codeChange(CodeChange $change): array
    {
        return ['class' => $change->class, 'method' => $change->method, 'scope' => $change->scope->value, 'location' => (string) $change->location];
    }

    /**
     * @return array<string, mixed>
     */
    private function nodeChange(NodeChange $change): array
    {
        return ['node' => $change->node->value, 'location' => (string) $change->location];
    }

    /**
     * @return array<string, mixed>
     */
    private function configChange(ConfigChange $change): array
    {
        return ['key' => $change->key, 'location' => (string) $change->location];
    }

    /**
     * @return array<string, mixed>
     */
    private function viewChange(ViewChange $change): array
    {
        return ['view' => $change->view, 'location' => (string) $change->location];
    }

    /**
     * @return array<string, mixed>
     */
    private function affected(Affected $affected): array
    {
        return [
            'id' => $affected->node->id->value,
            'kind' => $affected->node->kind->value,
            'label' => $affected->node->label,
            'confidence' => $affected->confidence->value,
            'evidence' => (string) $affected->evidence,
            'path' => $affected->path,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function tests(TestSelection $selection): array
    {
        return [
            'run' => array_map(static fn(SelectedTest $selected): array => [
                'id' => $selected->test->id,
                'name' => $selected->test->name,
                'file' => $selected->test->file,
                'confidence' => $selected->confidence->value,
                'because' => $selected->because,
            ], $selection->tests),
            'run_every_test' => $selection->runsEveryTest(),
            'files' => $selection->files(),
            'filter' => $selection->runsEveryTest() ? null : $selection->filter(),
            'every_test_has_a_file' => $selection->withoutFile() === [],
            'unknown_test_files' => $selection->unknownTestFiles,
            'untested' => $selection->untested,
            'not_covered' => $selection->notCovered,
            'shared' => $selection->shared,
        ];
    }
}
