<?php

declare(strict_types=1);

use Nexus\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Runs the server on the blog fixture, read from the source only, with the messages as its
 * input, one a line.
 *
 * @param list<array<string, mixed>|string> $messages each a message, or a line as it is
 */
function runMcp(array $messages, ?string $path = null): CommandTester
{
    $tester = new CommandTester(new Application()->find('mcp'));
    $tester->setInputs(array_map(static fn(array|string $message): string => is_string($message) ? $message : json_encode($message, JSON_THROW_ON_ERROR), $messages));
    $tester->execute(['path' => $path ?? fixturePath('blog'), '--static' => true], ['decorated' => false, 'capture_stderr_separately' => true]);

    return $tester;
}

/**
 * @return list<array<string, mixed>> the responses the server wrote, one a line, decoded
 */
function mcpResponses(CommandTester $tester): array
{
    return array_map(
        static fn(string $line): array => json_decode($line, true, flags: JSON_THROW_ON_ERROR),
        array_values(array_filter(explode("\n", $tester->getDisplay()), static fn(string $line): bool => $line !== '')),
    );
}

/**
 * A call of a tool of the server, as a client of the earlier revisions writes it.
 *
 * @param array<string, mixed> $arguments
 *
 * @return array<string, mixed>
 */
function mcpCall(int $id, string $tool, array $arguments = []): array
{
    return ['jsonrpc' => '2.0', 'id' => $id, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => (object) $arguments]];
}

it('serves one response a line until its input ends, and nothing for a notification or a blank line', function (): void {
    $tester = runMcp([
        ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-11-25', 'capabilities' => (object) [], 'clientInfo' => ['name' => 'test', 'version' => '1']]],
        ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'],
        '',
        ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list'],
        'no json',
    ]);
    $responses = mcpResponses($tester);

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and($tester->getErrorOutput())->toBe('')
        ->and(array_column($responses, 'id'))->toBe([1, 2, null])
        ->and($responses[0]['result']['serverInfo'])->toBe(['name' => 'nexus', 'title' => 'Nexus for Laravel', 'version' => Application::VERSION])
        ->and($responses[0]['result']['protocolVersion'])->toBe('2025-11-25')
        ->and(array_column($responses[1]['result']['tools'], 'name'))->toBe(['nexus_impact', 'nexus_graph_find', 'nexus_graph_node', 'nexus_check', 'nexus_contract', 'nexus_contract_changes', 'nexus_rules'])
        ->and($responses[2]['error']['code'])->toBe(-32700);
});

it('names what each tool takes, and which change nothing', function (): void {
    $tools = array_column(mcpResponses(runMcp([['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list']]))[0]['result']['tools'], null, 'name');

    expect(array_map(static fn(array $tool): array => array_keys($tool['inputSchema']['properties']), $tools))->toBe([
        'nexus_impact' => ['changes', 'base', 'coverage'],
        'nexus_graph_find' => ['text', 'kind'],
        'nexus_graph_node' => ['node', 'kind'],
        'nexus_check' => [],
        'nexus_contract' => [],
        'nexus_contract_changes' => ['base'],
        'nexus_rules' => [],
    ])
        ->and(array_map(static fn(array $tool): array => $tool['inputSchema']['required'], $tools))->toMatchArray(['nexus_impact' => [], 'nexus_graph_node' => ['node'], 'nexus_contract_changes' => ['base']])
        ->and(array_map(static fn(array $tool): bool => $tool['annotations']['readOnlyHint'], $tools))->toMatchArray(['nexus_impact' => true, 'nexus_check' => true, 'nexus_contract_changes' => false])
        ->and($tools['nexus_graph_node']['inputSchema']['properties']['kind']['enum'])->toContain('route', 'dropped_column');
});

it('gives the JSON report of the command each tool runs', function (): void {
    $responses = mcpResponses(runMcp([
        mcpCall(1, 'nexus_graph_find', ['text' => 'POST', 'kind' => 'model']),
        mcpCall(2, 'nexus_graph_node', ['node' => 'App\Models\Post', 'kind' => 'model']),
        mcpCall(3, 'nexus_impact', ['changes' => ['App\Repositories\EloquentTagRepository::forPost', 'comments']]),
        mcpCall(4, 'nexus_check'),
        mcpCall(5, 'nexus_contract'),
    ]));
    $results = array_map(static fn(array $response): array => $response['result']['structuredContent'], $responses);

    expect(array_column($responses, 'id'))->toBe([1, 2, 3, 4, 5])
        ->and(array_column(array_column($responses, 'result'), 'isError'))->toBe([false, false, false, false, false])
        ->and(array_column($results[0]['nodes'], 'id'))->toBe(['model:App\Models\Post', 'model:App\Models\PostTag'])
        ->and($results[1]['node']['id'])->toBe('model:App\Models\Post')
        ->and(array_column($results[1]['edges_from'], 'target'))->toBe(['table:posts'])
        ->and($results[2]['base'])->toBeNull()
        ->and(array_column($results[2]['changes']['code'], 'method'))->toBe(['forPost'])
        ->and(array_column($results[2]['affected'], 'id'))->toContain('model:App\Models\Comment', 'table:comments')
        ->and(array_keys($results[3]))->toContain('summary', 'findings')
        ->and(array_keys($results[4]['resources']))->toContain('App\Http\Resources\PostResource')
        ->and(json_decode($responses[0]['result']['content'][0]['text'], true, flags: JSON_THROW_ON_ERROR))->toBe($results[0]);
});

it('gives a failed result with what the command or the tool refuses', function (string $tool, array $arguments, string $reason): void {
    expect(mcpResponses(runMcp([mcpCall(1, $tool, $arguments)]))[0]['result'])->toBe(['content' => [['type' => 'text', 'text' => $reason]], 'isError' => true]);
})->with([
    'a node the graph does not have' => ['nexus_graph_node', ['node' => 'invoices'], 'The graph has no node invoices. Search for one with nexus_graph_find.'],
    'no node' => ['nexus_graph_node', [], 'The argument "node" is required.'],
    'a kind there is none of' => ['nexus_graph_find', ['kind' => 'view'], 'The argument "kind" must be one of route, action, job, listener, model, resource, table, column, dropped_column, migration.'],
    'neither a change nor a base' => ['nexus_impact', [], 'Give "changes", what is about to change, or "base", the revision the changes made are measured from; one of the two.'],
    'both a change and a base' => ['nexus_impact', ['changes' => ['posts'], 'base' => 'main'], 'Give "changes", what is about to change, or "base", the revision the changes made are measured from; one of the two.'],
    'a change that names nothing' => ['nexus_impact', ['changes' => ['App\Models\Invoice']], 'Nexus read no class, method or node App\Models\Invoice in the project. Name a method as Class::method, a class by its full name, or a node of the graph, which nexus_graph_find lists.'],
    'a coverage report without its directory' => ['nexus_impact', ['base' => 'main', 'coverage' => ''], 'Name the directory of the coverage report in "coverage", for example "build/coverage-xml".'],
    'an argument a tool does not have' => ['nexus_check', ['fix' => true], 'The tool takes no argument "fix"; it takes none.'],
    'no base to compare the contract with' => ['nexus_contract_changes', [], 'The argument "base" is required.'],
    'a project that sets no rules' => ['nexus_rules', [], 'The project sets no rules: give them under "rules" in nexus.json at its root.'],
]);

it('answers a client of the newest revision, which sends no handshake', function (): void {
    $meta = ['io.modelcontextprotocol/protocolVersion' => '2026-07-28', 'io.modelcontextprotocol/clientCapabilities' => (object) []];
    $responses = mcpResponses(runMcp([
        ['jsonrpc' => '2.0', 'id' => 'discover', 'method' => 'server/discover', 'params' => ['_meta' => $meta]],
        ['jsonrpc' => '2.0', 'id' => 'call', 'method' => 'tools/call', 'params' => ['name' => 'nexus_graph_find', 'arguments' => ['kind' => 'table'], '_meta' => $meta]],
    ]));

    expect($responses[0]['result'])->toMatchArray(['resultType' => 'complete', 'supportedVersions' => ['2026-07-28'], 'capabilities' => ['tools' => []], 'cacheScope' => 'public'])
        ->and($responses[1]['result']['resultType'])->toBe('complete')
        ->and($responses[1]['result']['_meta'])->toBe(['io.modelcontextprotocol/serverInfo' => ['name' => 'nexus', 'version' => Application::VERSION]])
        ->and(array_column($responses[1]['result']['structuredContent']['nodes'], 'id'))->toContain('table:posts');
});

it('does not start for a directory that is no Laravel project, and writes nothing on standard output', function (): void {
    $tester = runMcp([['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list']], sys_get_temp_dir());

    expect($tester->getStatusCode())->toBe(Command::FAILURE)
        ->and($tester->getDisplay())->toBe('')
        ->and($tester->getErrorOutput())->not->toBe('');
});
