<?php

declare(strict_types=1);

namespace Nexus\Benchmark;

use Nexus\Console\JitRestart;
use Nexus\Console\TerminalText;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * How the backtest reports lay out their tables and lists: as text for the terminal, with
 * terminal control characters shown as symbols and long lists cut short, or as Markdown to keep
 * with the code, with every item.
 */
final class ReportLayout
{
    private const int LISTED = 20;

    /**
     * Writes each table in a section of its own, then each list that has items.
     *
     * @param list<ReportTable> $tables
     * @param array<string, list<string>> $lists the items of each list, by title
     */
    public static function text(SymfonyStyle $io, array $tables, array $lists): void
    {
        foreach ($tables as $table) {
            $io->section($table->title);
            $io->table($table->columns, array_map(static fn(array $row): array => array_map(TerminalText::escape(...), $row), $table->rows));
        }

        foreach (array_filter($lists, static fn(array $items): bool => $items !== []) as $title => $items) {
            $io->section($title);
            $io->listing(array_map(TerminalText::escape(...), array_slice($items, 0, self::LISTED)));

            if (count($items) > self::LISTED) {
                $io->writeln(' … and ' . (count($items) - self::LISTED) . ' more. The JSON report lists all of them.');
            }
        }
    }

    /**
     * The PHP a report was measured on, such as "PHP 8.4.28 (Darwin, with the JIT)": the JIT
     * makes a run about two fifths faster, so the times of a report mean little without it.
     */
    public static function runtime(): string
    {
        return sprintf('PHP %s (%s%s)', PHP_VERSION, PHP_OS_FAMILY, new JitRestart()->isOn() ? ', with the JIT' : '');
    }

    /**
     * @param list<ReportTable> $tables
     * @param array<string, list<string>> $lists the items of each list, by title
     *
     * @return list<string> the lines of each table under a heading of its own, then of each list
     *                      that has items, each followed by a blank line
     */
    public static function markdown(array $tables, array $lists): array
    {
        $lines = [];

        foreach ($tables as $table) {
            $lines = [...$lines, "## {$table->title}", '', ...self::markdownTable($table), ''];
        }

        foreach (array_filter($lists, static fn(array $items): bool => $items !== []) as $title => $items) {
            $lines = [...$lines, "## {$title}", '', ...array_map(static fn(string $item): string => "- {$item}", $items), ''];
        }

        return $lines;
    }

    /**
     * @return list<string>
     */
    private static function markdownTable(ReportTable $table): array
    {
        return [self::markdownRow($table->columns), self::markdownRow(array_fill(0, count($table->columns), '---')), ...array_map(self::markdownRow(...), $table->rows)];
    }

    /**
     * @param list<string> $cells
     */
    private static function markdownRow(array $cells): string
    {
        return '| ' . implode(' | ', array_map(static fn(string $cell): string => str_replace('|', '\\|', $cell), $cells)) . ' |';
    }
}
