<?php

declare(strict_types=1);

namespace Nexus\Console\Report;

use Nexus\Diagnostics\Diagnostic;
use Nexus\Diagnostics\Severity;
use Nexus\Graph\NodeKind;
use Nexus\Impact\Affected;
use Nexus\Impact\ImpactResult;
use Nexus\Impact\SelectedTest;
use Nexus\Impact\TestSelection;
use Override;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The impact as GitHub Markdown, for a pull request comment or a job summary: what changed,
 * the warnings that limit what it shows, a count of the affected nodes of each kind with the
 * nodes folded away, the tests to run and the files Nexus cannot place yet. It says what the
 * text report says, without timings, so the same change gives the same comment.
 */
final readonly class ImpactMarkdownReport implements ImpactReport
{
    private const int ROW_LIMIT = 25;

    private const int LIST_LIMIT = 20;

    /**
     * Built from the version of Nexus the footer shows and the words both reports for people
     * use.
     */
    public function __construct(
        private string $version,
        private ImpactWording $wording,
    ) {}

    /**
     * Prints the report. When no change can alter what the project does, it says so in one
     * line under the title.
     */
    #[Override]
    public function render(ImpactResult $result, SymfonyStyle $io): void
    {
        $origin = $result->base === null ? 'changes named, not made yet' : 'the changes since ' . Markdown::code($result->base);
        $lines = ["### Nexus for Laravel: impact of {$origin}", ''];

        if ($result->changes->changesCode()) {
            $lines = [...$lines, ...$this->impact($result)];
        } else {
            $cosmetic = count($result->changes->cosmetic);
            $lines[] = $cosmetic === 0
                ? 'No changes.'
                : 'No code changed: ' . $this->wording->counted($cosmetic, 'file') . ' changed only in comments, layout or unused imports.';
            $lines[] = '';
        }

        $lines[] = "<sub>Nexus for Laravel {$this->version}</sub>";
        $io->writeln(implode("\n", $lines), OutputInterface::OUTPUT_RAW);
    }

    /**
     * @return list<string>
     */
    private function impact(ImpactResult $result): array
    {
        $tests = $result->tests === null ? '' : ' ' . $this->wording->toRun($result->tests);
        $kinds = $this->wording->shownKinds($result);
        $lines = [
            'Changed: ' . $this->wording->changes($result->changes) . '.',
            '',
            ...$this->warnings($result),
            '| ' . implode(' | ', array_map($this->wording->heading(...), $kinds)) . ' |',
            '|' . str_repeat(' ---: |', count($kinds)),
            '| ' . implode(' | ', array_map(static fn(NodeKind $kind): int => count($result->affected($kind)), $kinds)) . ' |',
            '',
            ($result->affected === [] ? 'Nothing in the graph is affected.' : $this->wording->headline($result) . ' may be affected.') . $tests,
            '',
        ];

        foreach ($kinds as $kind) {
            $lines = [...$lines, ...$this->affected($kind, $result->affected($kind))];
        }

        if ($result->tests !== null) {
            $lines = [...$lines, ...$this->tests($result->tests)];
        }

        return [...$lines, ...$this->unplaced($result->changes->unplaced)];
    }

    /**
     * What the analysis could not collect limits what the impact can show, so it comes first.
     *
     * @return list<string>
     */
    private function warnings(ImpactResult $result): array
    {
        $warnings = array_values(array_filter(
            $result->diagnostics(),
            static fn(Diagnostic $diagnostic): bool => $diagnostic->severity === Severity::Warning,
        ));
        $lines = [];

        if ($warnings !== []) {
            $lines[] = '**Warnings**';
            $lines[] = '';

            foreach ($warnings as $warning) {
                $lines[] = Markdown::block("{$warning->source}: {$warning->message}");
                $lines[] = '';
            }
        }

        if ($result->analysis->graph->countNodes(NodeKind::Route) === 0) {
            $lines[] = '**Note:** no routes were collected, so no route can show as affected.';
            $lines[] = '';
        }

        return $lines;
    }

    /**
     * @param list<Affected> $affected
     *
     * @return list<string>
     */
    private function affected(NodeKind $kind, array $affected): array
    {
        if ($affected === []) {
            return [];
        }

        $rows = array_map(fn(Affected $item): array => [
            Markdown::cell($item->node->label),
            $item->confidence->value,
            Markdown::cell($this->wording->because($item)),
        ], $affected);

        return $this->folded(
            $this->wording->heading($kind) . ' (' . count($affected) . ')',
            [ucfirst($kind->value), 'Confidence', 'Because'],
            $rows,
        );
    }

    /**
     * @return list<string>
     */
    private function tests(TestSelection $selection): array
    {
        $lines = ['#### Tests to run', '', $this->wording->toRun($selection), ''];
        $command = $this->wording->testCommand($selection);

        if ($command !== null) {
            $lines[] = Markdown::block($command, 'shell');
            $lines[] = '';
        }

        $unfound = count($selection->withoutFile());

        if ($unfound > 0 && ! $selection->runsEveryTest()) {
            $lines[] = "{$unfound} of the tests are in files Nexus cannot find, which the command leaves out: run them by name.";
            $lines[] = '';
        }

        $rows = [
            ...array_map(static fn(SelectedTest $selected): array => [
                Markdown::cell($selected->test->name),
                Markdown::cell($selected->test->file ?? 'unknown file'),
                $selected->confidence->value,
                Markdown::cell($selected->because),
            ], $selection->tests),
            ...array_map(static fn(string $file): array => [
                'every test in it',
                Markdown::cell($file),
                'certain',
                'changed, and the coverage report lists none of its tests',
            ], $selection->unknownTestFiles),
        ];

        if ($rows === []) {
            $lines[] = 'No test in the coverage report ran the changed code.';
            $lines[] = '';
        } else {
            $lines = [...$lines, ...$this->folded('Why each test runs (' . count($rows) . ')', ['Test', 'File', 'Confidence', 'Because'], $rows)];
        }

        return [
            ...$lines,
            ...$this->listed('Every test is to run: these changed files can change what any test does:', $selection->shared),
            ...$this->listed('No test ran this changed code:', $selection->untested),
            ...$this->listed('The coverage report does not cover these changed files:', $selection->notCovered),
        ];
    }

    /**
     * @param list<string> $unplaced
     *
     * @return list<string>
     */
    private function unplaced(array $unplaced): array
    {
        if ($unplaced === []) {
            return [];
        }

        return ['#### Not traced', '', ...$this->listed('Nexus cannot follow every change in these files yet:', $unplaced)];
    }

    /**
     * A table folded under its summary, so a long list does not push the rest of the comment
     * out of view.
     *
     * @param list<string> $headers
     * @param list<list<string>> $rows each cell already written as Markdown
     *
     * @return list<string>
     */
    private function folded(string $summary, array $headers, array $rows): array
    {
        $lines = [
            '<details>',
            "<summary>{$summary}</summary>",
            '',
            '| ' . implode(' | ', $headers) . ' |',
            '|' . str_repeat(' --- |', count($headers)),
        ];

        foreach (array_slice($rows, 0, self::ROW_LIMIT) as $row) {
            $lines[] = '| ' . implode(' | ', $row) . ' |';
        }

        $hidden = count($rows) - self::ROW_LIMIT;

        if ($hidden > 0) {
            $lines[] = '';
            $lines[] = "… and {$hidden} more. The JSON report lists all of them.";
        }

        return [...$lines, '', '</details>', ''];
    }

    /**
     * @param list<string> $items
     *
     * @return list<string>
     */
    private function listed(string $title, array $items): array
    {
        if ($items === []) {
            return [];
        }

        $lines = [$title, ''];

        foreach (array_slice($items, 0, self::LIST_LIMIT) as $item) {
            $lines[] = '- ' . Markdown::code($item);
        }

        $hidden = count($items) - self::LIST_LIMIT;

        if ($hidden > 0) {
            $lines[] = "- … and {$hidden} more. The JSON report lists all of them.";
        }

        return [...$lines, ''];
    }
}
