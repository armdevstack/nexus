<?php

declare(strict_types=1);

namespace Nexus\Console\Report;

use Nexus\Console\TerminalText;
use Nexus\Impact\SelectedTest;
use Nexus\Impact\TestSelection;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The tests to run for a change, as the impact text report shows them.
 */
final readonly class TestSelectionText
{
    private const int LIMIT = 30;

    /**
     * @param ImpactWording $wording builds the command that runs the tests
     */
    public function __construct(
        private ImpactWording $wording,
    ) {}

    /**
     * Prints the "Tests to run" section: the changed files that make every test run, the
     * tests with why each runs, a `php artisan test` command for their files, and the changed
     * code that no test ran or the coverage report does not cover.
     */
    public function render(TestSelection $selection, SymfonyStyle $io): void
    {
        $io->section('Tests to run');
        $this->renderList(' Every test is to run: these changed files can change what any test does:', $selection->shared, $io);

        if ($selection->files() === [] && $selection->tests === []) {
            $io->writeln(' No test in the coverage report ran the changed code.');
        } else {
            $this->renderTests($selection, $io);
        }

        $command = $this->wording->testCommand($selection);

        if ($command !== null) {
            $io->writeln(' Run them: ' . TerminalText::escape($command));
        }

        $unfound = count($selection->withoutFile());

        if ($unfound > 0 && ! $selection->runsEveryTest()) {
            $io->writeln(" {$unfound} of the tests are in files Nexus cannot find, which the command leaves out: run them by name.");
        }

        $this->renderList(' No test ran this changed code:', $selection->untested, $io);
        $this->renderList(' The coverage report does not cover these changed files:', $selection->notCovered, $io);
    }

    private function renderTests(TestSelection $selection, SymfonyStyle $io): void
    {
        $rows = array_map(static fn(SelectedTest $selected): array => [
            TerminalText::escape($selected->test->name),
            TerminalText::escape($selected->test->file ?? 'unknown file'),
            $selected->confidence->value,
            TerminalText::escape($selected->because),
        ], $selection->tests);
        $unknownTestFiles = array_map(static fn(string $file): array => ['every test in it', TerminalText::escape($file), 'certain', 'changed, and the coverage report lists none of its tests'], $selection->unknownTestFiles);

        $io->table(['Test', 'File', 'Confidence', 'Because'], array_slice([...$rows, ...$unknownTestFiles], 0, self::LIMIT));
        $hidden = count($rows) + count($unknownTestFiles) - self::LIMIT;

        if ($hidden > 0) {
            $io->writeln(" … and {$hidden} more. The JSON report lists all of them.");
        }
    }

    /**
     * @param list<string> $items
     */
    private function renderList(string $title, array $items, SymfonyStyle $io): void
    {
        if ($items === []) {
            return;
        }

        $io->writeln($title);
        $io->listing(array_map(TerminalText::escape(...), $items));
    }
}
