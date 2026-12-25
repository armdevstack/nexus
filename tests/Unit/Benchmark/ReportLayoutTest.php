<?php

declare(strict_types=1);

use Nexus\Benchmark\ReportLayout;
use Nexus\Benchmark\ReportTable;
use Nexus\Console\JitRestart;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;

it('writes the tables and the lists that have items as Markdown, with every item', function (): void {
    $lines = ReportLayout::markdown(
        [new ReportTable('Placement', ['Project', 'Head'], [['blog', 'a|b']])],
        ['Failures' => array_map(static fn(int $commit): string => "blog c{$commit} TypeError", range(1, 25)), 'Disagreements' => []],
    );

    expect(array_slice($lines, 0, 7))->toBe(['## Placement', '', '| Project | Head |', '| --- | --- |', '| blog | a\|b |', '', '## Failures'])
        ->and($lines)->toHaveCount(34)
        ->and($lines[32])->toBe('- blog c25 TypeError')
        ->and($lines)->not->toContain('## Disagreements');
});

it('writes the tables and the first items of each list as text, with control characters shown', function (): void {
    $output = new BufferedOutput();

    ReportLayout::text(
        new SymfonyStyle(new ArrayInput([]), $output),
        [new ReportTable('Placement', ['Project'], [["blog\e[2J"]])],
        ['Failures' => array_map(static fn(int $commit): string => "blog c{$commit} TypeError", range(1, 25)), 'Disagreements' => []],
    );
    $text = $output->fetch();

    expect($text)->toContain('Placement', "blog\u{241B}[2J", '* blog c20 TypeError', '… and 5 more. The JSON report lists all of them.')
        ->not->toContain('blog c21 ', 'Disagreements', "\e");
});

it('names the PHP a report was measured on, and the JIT when it compiles the run', function (): void {
    $jit = new JitRestart()->isOn() ? ', with the JIT' : '';

    expect(ReportLayout::runtime())->toBe('PHP ' . PHP_VERSION . ' (' . PHP_OS_FAMILY . $jit . ')');
});
