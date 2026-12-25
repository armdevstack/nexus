<?php

declare(strict_types=1);

use Symfony\Component\Process\Process;

/**
 * Connects the official MCP client to `nexus mcp` on the blog fixture, read from the source
 * only, and makes the calls; the client checks every message of the server against the schema
 * of the protocol as it takes it.
 *
 * @param string $modules the node_modules that hold @modelcontextprotocol/sdk, as
 *                        NEXUS_TEST_MCP_SDK names it
 * @param list<array{name: string, arguments: array<string, mixed>}> $calls
 *
 * @return array<string, mixed> what the client took: the server, its tools and the result of
 *                              each call
 */
function mcpClientReport(string $modules, array $calls): array
{
    $root = temporaryDirectory();
    copy(__DIR__ . '/mcp/probe.mjs', "{$root}/probe.mjs");
    symlink($modules, "{$root}/node_modules");
    file_put_contents("{$root}/calls.json", json_encode($calls, JSON_THROW_ON_ERROR));
    $server = [dirname(__DIR__, 2) . '/bin/nexus', 'mcp', fixturePath('blog'), '--static'];

    try {
        $client = new Process(['node', 'probe.mjs', PHP_BINARY, json_encode($server, JSON_THROW_ON_ERROR), 'calls.json'], $root, timeout: 120.0);
        $client->mustRun();

        return json_decode($client->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    } finally {
        removeDirectory($root);
    }
}

it('serves the official MCP client: the handshake, a ping, the tools and their calls', function (): void {
    $modules = getenv('NEXUS_TEST_MCP_SDK');

    if (! is_string($modules) || $modules === '') {
        $this->markTestSkipped('Set NEXUS_TEST_MCP_SDK to the node_modules that hold @modelcontextprotocol/sdk to connect its client to the server.');
    }

    $report = mcpClientReport($modules, [
        ['name' => 'nexus_graph_node', 'arguments' => ['node' => 'posts.user_id']],
        ['name' => 'nexus_impact', 'arguments' => ['changes' => ['App\Models\Post']]],
        ['name' => 'nexus_graph_node', 'arguments' => ['node' => 'invoices']],
        ['name' => 'nexus_missing', 'arguments' => []],
    ]);

    expect($report['server'])->toMatchArray(['name' => 'nexus', 'title' => 'Nexus for Laravel'])
        ->and($report['capabilities'])->toBe(['tools' => []])
        ->and($report['instructions'])->toStartWith('Nexus for Laravel reads a Laravel project into a graph')
        ->and($report['ping'])->toBe([])
        ->and(array_column($report['tools'], 'name'))->toBe(['nexus_impact', 'nexus_graph_find', 'nexus_graph_node', 'nexus_check', 'nexus_contract', 'nexus_contract_changes', 'nexus_rules'])
        ->and($report['calls'][0]['isError'])->toBeFalse()
        ->and($report['calls'][0]['structuredContent']['node']['id'])->toBe('column:posts.user_id')
        ->and(json_decode($report['calls'][0]['content'][0]['text'], true, flags: JSON_THROW_ON_ERROR))->toBe($report['calls'][0]['structuredContent'])
        ->and($report['calls'][1]['structuredContent']['base'])->toBeNull()
        ->and(array_column($report['calls'][1]['structuredContent']['affected'], 'id'))->toContain('model:App\Models\Post')
        ->and($report['calls'][2])->toBe(['content' => [['type' => 'text', 'text' => 'The graph has no node invoices. Search for one with nexus_graph_find.']], 'isError' => true])
        ->and($report['calls'][3])->toBe(['thrown' => ['code' => -32602, 'message' => 'MCP error -32602: Unknown tool: nexus_missing']]);
});
