<?php

declare(strict_types=1);

namespace Nexus\Console\Report;

use Nexus\Console\TerminalText;
use Nexus\Diagnostics\Diagnostic;
use Nexus\Diagnostics\Severity;
use Nexus\Graph\NodeKind;
use Nexus\Impact\Affected;
use Nexus\Impact\ImpactResult;
use Override;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The impact for a person to read: what changed, the warnings that limit what it shows, the
 * affected nodes of each kind with why each is affected, the tests to run and the files Nexus
 * cannot place yet.
 */
final readonly class ImpactTextReport implements ImpactReport
{
    private const int UNPLACED_LIMIT = 20;

    /**
     * Built from the version of Nexus the title shows, the text that lists the tests to run and
     * the words both reports for people use.
     */
    public function __construct(
        private string $version,
        private TestSelectionText $tests,
        private ImpactWording $wording,
    ) {}

    /**
     * Prints the report. When no change can alter what the project does, a single line after
     * the project details says so and counts the files changed only in comments, layout or
     * unused imports.
     */
    #[Override]
    public function render(ImpactResult $result, SymfonyStyle $io): void
    {
        $project = $result->analysis->project;
        $base = TerminalText::escape($result->base ?? '');
        $io->title("Nexus for Laravel {$this->version}");
        $io->definitionList(
            ['Project' => TerminalText::escape($project->root)],
            ['Laravel' => TerminalText::escape($project->laravelVersion ?? 'unknown')],
            // Changes named with --of are not made yet, so no revision holds them.
            $result->base === null ? ['Changes' => 'named, not made yet'] : ['Base' => $base],
        );

        if (! $result->changes->changesCode()) {
            $cosmetic = count($result->changes->cosmetic);
            $io->success($cosmetic === 0
                ? "No changes since {$base}."
                : "No code changed since {$base}: " . $this->wording->counted($cosmetic, 'file') . ' changed only in comments, layout or unused imports.');

            return;
        }

        $io->writeln(' Changed: ' . TerminalText::escape($this->wording->changes($result->changes)) . '.');
        $this->renderWarnings($result, $io);
        $kinds = $this->wording->shownKinds($result);
        $io->table(['Affected', 'Count'], array_map(
            fn(NodeKind $kind): array => [$this->wording->heading($kind), count($result->affected($kind))],
            $kinds,
        ));

        foreach ($kinds as $kind) {
            $this->renderAffected($kind, $result->affected($kind), $io);
        }

        if ($result->tests !== null) {
            $this->tests->render($result->tests, $io);
        }

        $this->renderUnplaced($result->changes->unplaced, $io);

        $tests = $result->tests === null ? '' : ' ' . $this->wording->toRun($result->tests);
        $io->success($result->affected === []
            ? sprintf('Nothing in the graph is affected.%s Measured in %.2f s.', $tests, $result->durationSeconds)
            : sprintf('%s may be affected.%s Measured in %.2f s.', $this->wording->headline($result), $tests, $result->durationSeconds));
    }

    /**
     * What the analysis could not collect limits what the impact can show.
     */
    private function renderWarnings(ImpactResult $result, SymfonyStyle $io): void
    {
        $warnings = array_filter(
            $result->diagnostics(),
            static fn(Diagnostic $diagnostic): bool => $diagnostic->severity === Severity::Warning,
        );

        foreach ($warnings as $warning) {
            $io->warning(TerminalText::visible("{$warning->source}: {$warning->message}"));
        }

        if ($result->analysis->graph->countNodes(NodeKind::Route) === 0) {
            $io->note('No routes were collected, so no route can show as affected.');
        }
    }

    /**
     * @param list<Affected> $affected
     */
    private function renderAffected(NodeKind $kind, array $affected, SymfonyStyle $io): void
    {
        if ($affected === []) {
            return;
        }

        $io->section($this->wording->heading($kind));
        $io->table([ucfirst($kind->value), 'Confidence', 'Because'], array_map(
            fn(Affected $item): array => [
                TerminalText::escape($item->node->label),
                $item->confidence->value,
                TerminalText::escape($this->wording->because($item)),
            ],
            $affected,
        ));
    }

    /**
     * @param list<string> $unplaced
     */
    private function renderUnplaced(array $unplaced, SymfonyStyle $io): void
    {
        if ($unplaced === []) {
            return;
        }

        $io->section('Not traced');
        $io->writeln(' Nexus cannot follow every change in these files yet:');
        $io->listing(array_map(TerminalText::escape(...), array_slice($unplaced, 0, self::UNPLACED_LIMIT)));
        $hidden = count($unplaced) - self::UNPLACED_LIMIT;

        if ($hidden > 0) {
            $io->writeln(" … and {$hidden} more. The JSON report lists all of them.");
        }
    }
}
