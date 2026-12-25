<?php

declare(strict_types=1);

use Nexus\Mcp\Arguments;
use Nexus\Mcp\Server;
use Nexus\Mcp\ServerInfo;
use Nexus\Mcp\Tool;
use Nexus\Mcp\ToolDefinition;
use Nexus\Mcp\ToolResult;

/**
 * A server with one tool, `greet`, which greets the name it is given, in a language when one
 * is given, and fails for the name "nobody".
 */
function greetingServer(): Server
{
    $greet = new class implements Tool {
        public function definition(): ToolDefinition
        {
            return new ToolDefinition('greet', 'Greet', 'Greets someone.', ['name' => ['type' => 'string'], 'languages' => ['type' => 'array', 'items' => ['type' => 'string']]], ['name']);
        }

        public function call(array $arguments): ToolResult
        {
            $arguments = Arguments::of($arguments, ['name', 'languages']);
            $name = $arguments->required('name');

            return $name === 'nobody' ? ToolResult::failed('There is nobody to greet.') : ToolResult::of(['greeting' => "Hello, {$name}", 'languages' => $arguments->strings('languages')]);
        }
    };

    return new Server(new ServerInfo('greeter', 'Greeter', '1.2.3', 'Call greet.'), [$greet]);
}

/**
 * The response of the greeting server to a message, decoded; null when it sends none.
 *
 * @param array<string, mixed>|string $message a message, or the line as it is
 *
 * @return array<string, mixed>|null
 */
function mcpResponse(array|string $message): ?array
{
    $line = greetingServer()->handle(is_string($message) ? $message : json_encode($message, JSON_THROW_ON_ERROR));

    expect($line === null || ! str_contains($line, "\n"))->toBeTrue();

    return $line === null ? null : json_decode($line, true, flags: JSON_THROW_ON_ERROR);
}

/**
 * The `_meta` every request of the 2026-07-28 revision carries.
 */
const MODERN_META = ['io.modelcontextprotocol/protocolVersion' => '2026-07-28', 'io.modelcontextprotocol/clientCapabilities' => []];

const GREET_DEFINITION = [
    'name' => 'greet',
    'title' => 'Greet',
    'description' => 'Greets someone.',
    'inputSchema' => ['type' => 'object', 'properties' => ['name' => ['type' => 'string'], 'languages' => ['type' => 'array', 'items' => ['type' => 'string']]], 'required' => ['name'], 'additionalProperties' => false],
    'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'openWorldHint' => false],
];

it('answers the handshake of the earlier revisions with the version asked for, or the newest it speaks that way', function (mixed $asked, string $answered): void {
    expect(mcpResponse(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => $asked, 'capabilities' => [], 'clientInfo' => ['name' => 'test', 'version' => '1']]]))->toBe([
        'jsonrpc' => '2.0',
        'id' => 1,
        'result' => [
            'protocolVersion' => $answered,
            'capabilities' => ['tools' => []],
            'serverInfo' => ['name' => 'greeter', 'title' => 'Greeter', 'version' => '1.2.3'],
            'instructions' => 'Call greet.',
        ],
    ]);
})->with([
    'the newest with a handshake' => ['2025-11-25', '2025-11-25'],
    'the first' => ['2024-11-05', '2024-11-05'],
    'one it does not know' => ['1999-01-01', '2025-11-25'],
    'none' => [null, '2025-11-25'],
]);

it('writes empty objects as objects, never as lists', function (): void {
    $server = greetingServer();

    expect($server->handle('{"jsonrpc":"2.0","id":"a","method":"ping"}'))->toBe('{"jsonrpc":"2.0","id":"a","result":{}}')
        ->and($server->handle('{"jsonrpc":"2.0","id":1,"method":"initialize","params":{}}'))->toContain('"capabilities":{"tools":{}}');
});

it('lists and calls its tools for a client of the earlier revisions', function (): void {
    expect(mcpResponse(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list']))->toBe(['jsonrpc' => '2.0', 'id' => 2, 'result' => ['tools' => [GREET_DEFINITION]]])
        ->and(mcpResponse(['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call', 'params' => ['name' => 'greet', 'arguments' => ['name' => 'Ada', 'languages' => ['en']]]]))->toBe([
            'jsonrpc' => '2.0',
            'id' => 3,
            'result' => [
                'content' => [['type' => 'text', 'text' => '{"greeting":"Hello, Ada","languages":["en"]}']],
                'isError' => false,
                'structuredContent' => ['greeting' => 'Hello, Ada', 'languages' => ['en']],
            ],
        ]);
});

it('answers a client of the newest revision without a handshake, each result complete and signed', function (): void {
    $signed = ['io.modelcontextprotocol/serverInfo' => ['name' => 'greeter', 'version' => '1.2.3']];

    expect(mcpResponse(['jsonrpc' => '2.0', 'id' => 'd', 'method' => 'server/discover', 'params' => ['_meta' => MODERN_META]]))->toBe([
        'jsonrpc' => '2.0',
        'id' => 'd',
        'result' => ['resultType' => 'complete', 'supportedVersions' => ['2026-07-28'], 'capabilities' => ['tools' => []], 'instructions' => 'Call greet.', 'ttlMs' => 3600000, 'cacheScope' => 'public', '_meta' => $signed],
    ])
        ->and(mcpResponse(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list', 'params' => ['_meta' => MODERN_META]])['result'])->toBe(['resultType' => 'complete', 'tools' => [GREET_DEFINITION], 'ttlMs' => 3600000, 'cacheScope' => 'public', '_meta' => $signed])
        ->and(mcpResponse(['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call', 'params' => ['name' => 'greet', 'arguments' => ['name' => 'Ada'], '_meta' => MODERN_META]])['result'])->toBe([
            'resultType' => 'complete',
            'content' => [['type' => 'text', 'text' => '{"greeting":"Hello, Ada","languages":[]}']],
            'isError' => false,
            'structuredContent' => ['greeting' => 'Hello, Ada', 'languages' => []],
            '_meta' => $signed,
        ]);
});

it('refuses a request of the newest revision it cannot serve, saying what it speaks', function (array $request, array $error): void {
    expect(mcpResponse(['jsonrpc' => '2.0', 'id' => 9, ...$request]))->toBe(['jsonrpc' => '2.0', 'id' => 9, 'error' => $error]);
})->with([
    'another version' => [
        ['method' => 'tools/list', 'params' => ['_meta' => ['io.modelcontextprotocol/protocolVersion' => '2027-01-01', 'io.modelcontextprotocol/clientCapabilities' => []]]],
        ['code' => -32022, 'message' => 'Unsupported protocol version', 'data' => ['supported' => ['2026-07-28'], 'requested' => '2027-01-01']],
    ],
    'a version that is no text' => [
        ['method' => 'tools/list', 'params' => ['_meta' => ['io.modelcontextprotocol/protocolVersion' => 2026]]],
        ['code' => -32602, 'message' => 'The protocol version in _meta is a string.'],
    ],
    'no client capabilities' => [
        ['method' => 'tools/list', 'params' => ['_meta' => ['io.modelcontextprotocol/protocolVersion' => '2026-07-28']]],
        ['code' => -32602, 'message' => 'A request names the capabilities of its client in _meta, as an object.'],
    ],
    'a discovery without a version, which a client that falls back to the handshake expects to fail' => [
        ['method' => 'server/discover'],
        ['code' => -32602, 'message' => 'server/discover needs the protocol version of the request in _meta.'],
    ],
    'a ping, which that revision no longer has' => [
        ['method' => 'ping', 'params' => ['_meta' => MODERN_META]],
        ['code' => -32601, 'message' => 'Method not found: ping'],
    ],
]);

it('gives a failed result, not an error, for a tool that fails or cannot use its arguments', function (array $arguments, string $reason): void {
    expect(mcpResponse(['jsonrpc' => '2.0', 'id' => 4, 'method' => 'tools/call', 'params' => ['name' => 'greet', 'arguments' => $arguments]]))->toBe([
        'jsonrpc' => '2.0',
        'id' => 4,
        'result' => ['content' => [['type' => 'text', 'text' => $reason]], 'isError' => true],
    ]);
})->with([
    'a failure of the tool' => [['name' => 'nobody'], 'There is nobody to greet.'],
    'a missing argument' => [[], 'The argument "name" is required.'],
    'an empty argument' => [['name' => ''], 'The argument "name" is required.'],
    'an argument of another type' => [['name' => 7], 'The argument "name" must be a string.'],
    'a list of another type' => [['name' => 'Ada', 'languages' => ['en', 7]], 'The argument "languages" must be a list of strings.'],
    'an argument the tool does not have' => [['name' => 'Ada', 'loud' => true], 'The tool takes no argument "loud"; it takes name, languages.'],
]);

it('answers what is no request it can serve with a JSON-RPC error', function (string $line, ?string $id, int $code, string $message): void {
    expect(mcpResponse($line))->toBe(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]]);
})->with([
    'no JSON' => ['{"jsonrpc":', null, -32700, 'Parse error'],
    'a batch' => ['[{"jsonrpc":"2.0","id":1,"method":"ping"}]', null, -32600, 'Invalid request: a message is one JSON object; batches are not taken'],
    'a value that is no object' => ['"ping"', null, -32600, 'Invalid request: a message is one JSON object; batches are not taken'],
    'a null id' => ['{"jsonrpc":"2.0","id":null,"method":"ping"}', null, -32600, 'Invalid request: the id of a request is a string or an integer'],
    'no method' => ['{"jsonrpc":"2.0","id":"x"}', 'x', -32600, 'Invalid request: a request names its method'],
    'params that are no object' => ['{"jsonrpc":"2.0","id":"x","method":"tools/list","params":"all"}', 'x', -32602, 'The params of a request are an object.'],
    'a method it does not have' => ['{"jsonrpc":"2.0","id":"x","method":"resources/list"}', 'x', -32601, 'Method not found: resources/list'],
    'a tool it does not have' => ['{"jsonrpc":"2.0","id":"x","method":"tools/call","params":{"name":"shout"}}', 'x', -32602, 'Unknown tool: shout'],
    'a call that names no tool' => ['{"jsonrpc":"2.0","id":"x","method":"tools/call","params":{}}', 'x', -32602, 'Unknown tool: the call names none'],
    'arguments that are no object' => ['{"jsonrpc":"2.0","id":"x","method":"tools/call","params":{"name":"greet","arguments":"Ada"}}', 'x', -32602, 'The arguments of a call are an object.'],
]);

it('sends nothing for a notification, known or not, or for a response of the client', function (string $line): void {
    expect(greetingServer()->handle($line))->toBeNull();
})->with([
    'the end of the handshake' => ['{"jsonrpc":"2.0","method":"notifications/initialized"}'],
    'a cancellation' => ['{"jsonrpc":"2.0","method":"notifications/cancelled","params":{"requestId":3}}'],
    'a notification it does not know' => ['{"jsonrpc":"2.0","method":"notifications/unknown"}'],
    'a notification of a method that is a request' => ['{"jsonrpc":"2.0","method":"tools/list"}'],
    'a response' => ['{"jsonrpc":"2.0","id":5,"result":{}}'],
    'an error response' => ['{"jsonrpc":"2.0","id":5,"error":{"code":-1,"message":"no"}}'],
]);

it('keeps a result on one line whatever text it holds', function (): void {
    $line = greetingServer()->handle(json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'greet', 'arguments' => ['name' => "Ada\nLovelace \u{2028} / é"]]], JSON_THROW_ON_ERROR));

    expect($line)->not->toContain("\n")
        ->and(json_decode((string) $line, true, flags: JSON_THROW_ON_ERROR)['result']['structuredContent']['greeting'])->toBe("Hello, Ada\nLovelace \u{2028} / é");
});
