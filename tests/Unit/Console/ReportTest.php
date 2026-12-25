<?php

declare(strict_types=1);

use Nexus\Analysis\AnalysisResult;
use Nexus\Console\Report\JsonReport;
use Nexus\Console\Report\TextReport;
use Nexus\Diagnostics\Diagnostic;
use Nexus\Diagnostics\Severity;
use Nexus\Graph\Graph;
use Nexus\Graph\Node;
use Nexus\Graph\NodeId;
use Nexus\Graph\NodeKind;
use Nexus\Project\Project;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;

function renderReport(TextReport|JsonReport $report, AnalysisResult $result): string
{
    $output = new BufferedOutput();
    $report->render($result, '.nexus/index.sqlite', new SymfonyStyle(new ArrayInput([]), $output));

    return $output->fetch();
}

it('prints text from the project as it is, not as console markup', function (): void {
    $result = analysisResult(
        new Project('/projects/<info>shop</info>', '12.0.0', []),
        new Graph(),
        [new Diagnostic(Severity::Notice, 'migrations', 'Unknown blueprint method <error>money</error>().')],
        0.1,
    );

    expect(renderReport(new TextReport('test'), $result))
        ->toContain('/projects/<info>shop</info>', '<error>money</error>');
});

it('shows terminal control characters from the project instead of sending them to the terminal', function (): void {
    $result = analysisResult(
        new Project("/projects/\e[8mshop", '12.0.0', []),
        new Graph(),
        [new Diagnostic(Severity::Warning, 'routes', "artisan failed: \e]0;owned\x07\e[2J\r\nsecond line\xC2\x9B")],
        0.1,
    );

    expect(renderReport(new TextReport('test'), $result))
        ->not->toContain("\e", "\x07", "\r", "\xC2\x9B")
        ->toContain("/projects/\u{241B}[8mshop", "artisan failed: \u{241B}]0;owned\u{2407}\u{241B}[2J", "second line\u{FFFD}");
});

it('shows the characters that reorder text on screen instead of letting them reorder it', function (): void {
    $result = analysisResult(
        new Project('/projects/shop', '12.0.0', []),
        new Graph(),
        [new Diagnostic(Severity::Notice, 'models', "Model App\\Models\\User\u{202E}nimda\u{202C} maps to table users\u{2067}x\u{2069}.")],
        0.1,
    );

    expect(renderReport(new TextReport('test'), $result))
        ->not->toContain("\u{202E}", "\u{202C}", "\u{2067}", "\u{2069}")
        ->toContain("App\\Models\\User\u{FFFD}nimda\u{FFFD} maps to table users\u{FFFD}x\u{FFFD}.");
});

it('writes valid JSON when the project contains text that is not valid UTF-8', function (): void {
    $graph = new Graph();
    $graph->addNode(new Node(NodeId::table("caf\xE9"), NodeKind::Table, "caf\xE9", ['created_by' => null]));
    $result = analysisResult(new Project('/projects/shop', null, []), $graph, [], 0.1);

    $report = json_decode(renderReport(new JsonReport(), $result), true, flags: JSON_THROW_ON_ERROR);

    expect($report['nodes'][0]['label'])->toBe("caf\u{FFFD}");
});

it('prints the JSON report verbatim, without interpreting console markup', function (): void {
    $graph = new Graph();
    $graph->addNode(new Node(NodeId::table('<comment>x</comment>'), NodeKind::Table, '<comment>x</comment>', []));
    $result = analysisResult(new Project('/projects/shop', null, []), $graph, [], 0.1);

    expect(renderReport(new JsonReport(), $result))->toContain('"label": "<comment>x</comment>"');
});
