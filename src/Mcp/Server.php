<?php

declare(strict_types=1);

namespace Nexus\Mcp;

use JsonException;
use Nexus\NexusException;
use stdClass;
use Throwable;

/**
 * A Model Context Protocol server that offers tools, one JSON-RPC message at a time, whatever
 * carries the messages. It speaks to clients of both generations of the protocol: one that
 * opens with `initialize`, as the revisions up to 2025-11-25 do, is answered as those revisions
 * say; a request that carries the protocol version in its `_meta`, as revision 2026-07-28
 * does, is answered as that revision says, with no state kept between requests.
 */
final readonly class Server
{
    /**
     * The revision whose requests carry their protocol version themselves.
     */
    public const string MODERN_VERSION = '2026-07-28';

    /**
     * The revisions that open with `initialize`, the newest first.
     */
    public const array LEGACY_VERSIONS = ['2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05'];

    private const string META = '_meta';

    private const string VERSION_KEY = 'io.modelcontextprotocol/protocolVersion';

    private const string CLIENT_CAPABILITIES_KEY = 'io.modelcontextprotocol/clientCapabilities';

    private const string SERVER_INFO_KEY = 'io.modelcontextprotocol/serverInfo';

    /**
     * How long a client may keep what the server tells of itself and its tools, which do not
     * change while it runs: an hour, in milliseconds.
     */
    private const int TTL_MS = 3_600_000;

    /**
     * @param list<Tool> $tools the tools, in the order clients list them
     */
    public function __construct(
        private ServerInfo $info,
        private array $tools,
    ) {}

    /**
     * Answers one message.
     *
     * @param string $line the message as the client wrote it
     *
     * @return string|null the response, on one line; null for a message that gets none: a
     *                     notification, or a response of the client
     */
    public function handle(string $line): ?string
    {
        try {
            $message = Json::decode($line);
        } catch (JsonException) {
            return $this->failure(null, RpcError::parseError());
        }

        if (! is_array($message) || array_is_list($message)) {
            return $this->failure(null, RpcError::invalidRequest('a message is one JSON object; batches are not taken'));
        }

        return $this->answer($message);
    }

    /**
     * @param array<array-key, mixed> $message
     */
    private function answer(array $message): ?string
    {
        $method = $message['method'] ?? null;
        $id = $message['id'] ?? null;

        // A notification asks for nothing, and a response answers nothing the server asked.
        if (! array_key_exists('id', $message) || (! is_string($method) && (isset($message['result']) || isset($message['error'])))) {
            return null;
        }

        if (! is_string($id) && ! is_int($id)) {
            return $this->failure(null, RpcError::invalidRequest('the id of a request is a string or an integer'));
        }

        try {
            return Json::encode(['jsonrpc' => '2.0', 'id' => $id, 'result' => $this->result($method, $message['params'] ?? [])]);
        } catch (RpcError $error) {
            return $this->failure($id, $error);
        } catch (Throwable $fault) {
            // A fault in a tool must not end the server, nor leave the request unanswered.
            return $this->failure($id, RpcError::internal($fault->getMessage()));
        }
    }

    private function failure(string|int|null $id, RpcError $error): string
    {
        return Json::encode(['jsonrpc' => '2.0', 'id' => $id, 'error' => $error->toArray()]);
    }

    /**
     * @return array<string, mixed>|stdClass the result of the method, as the generation of the
     *                                       request writes it
     *
     * @throws RpcError
     */
    private function result(mixed $method, mixed $params): array|stdClass
    {
        if (! is_string($method)) {
            throw RpcError::invalidRequest('a request names its method');
        }

        if (! is_array($params)) {
            throw RpcError::invalidParams('The params of a request are an object.');
        }

        $isModern = $this->isModern($params);
        $result = match ($method) {
            'initialize' => $this->initialize($params),
            'ping' => $isModern ? throw RpcError::methodNotFound($method) : [],
            'server/discover' => $isModern ? $this->discover() : throw RpcError::invalidParams('server/discover needs the protocol version of the request in _meta.'),
            'tools/list' => ['tools' => array_map(static fn(Tool $tool): array => $tool->definition()->toArray(), $this->tools), ...($isModern ? $this->cacheable() : [])],
            'tools/call' => $this->call($params),
            default => throw RpcError::methodNotFound($method),
        };

        // PHP writes an empty array as a list, and a result is an object.
        return match (true) {
            $isModern => ['resultType' => 'complete', ...$result, self::META => [self::SERVER_INFO_KEY => ['name' => $this->info->name, 'version' => $this->info->version]]],
            $result === [] => new stdClass(),
            default => $result,
        };
    }

    /**
     * Whether the request is of the generation that carries its protocol version itself.
     *
     * @param array<array-key, mixed> $params
     *
     * @throws RpcError when it names a version the server does not speak that way, or leaves
     *                  out what that generation requires of every request
     */
    private function isModern(array $params): bool
    {
        $meta = $params[self::META] ?? null;

        if (! is_array($meta) || ! array_key_exists(self::VERSION_KEY, $meta)) {
            return false;
        }

        $version = $meta[self::VERSION_KEY];

        if (! is_string($version)) {
            throw RpcError::invalidParams('The protocol version in _meta is a string.');
        }

        if ($version !== self::MODERN_VERSION) {
            throw RpcError::unsupportedVersion($version, [self::MODERN_VERSION]);
        }

        if (! is_array($meta[self::CLIENT_CAPABILITIES_KEY] ?? null)) {
            throw RpcError::invalidParams('A request names the capabilities of its client in _meta, as an object.');
        }

        return true;
    }

    /**
     * The handshake of the revisions that have one: the version the client asked for when the
     * server speaks it, else the newest it speaks that way.
     *
     * @param array<array-key, mixed> $params
     *
     * @return array<string, mixed>
     */
    private function initialize(array $params): array
    {
        $requested = $params['protocolVersion'] ?? null;

        return [
            'protocolVersion' => in_array($requested, self::LEGACY_VERSIONS, true) ? $requested : self::LEGACY_VERSIONS[0],
            'capabilities' => $this->capabilities(),
            'serverInfo' => ['name' => $this->info->name, 'title' => $this->info->title, 'version' => $this->info->version],
            'instructions' => $this->info->instructions,
        ];
    }

    /**
     * What a client of the newest revision asks first: the versions and the capabilities of
     * the server.
     *
     * @return array<string, mixed>
     */
    private function discover(): array
    {
        return [
            'supportedVersions' => [self::MODERN_VERSION],
            'capabilities' => $this->capabilities(),
            'instructions' => $this->info->instructions,
            ...$this->cacheable(),
        ];
    }

    /**
     * @return array<string, mixed> tools, whose list never changes while the server runs
     */
    private function capabilities(): array
    {
        return ['tools' => new stdClass()];
    }

    /**
     * @return array<string, mixed> how long, and for whom, a client may keep a result that is
     *                              the same for every client
     */
    private function cacheable(): array
    {
        return ['ttlMs' => self::TTL_MS, 'cacheScope' => 'public'];
    }

    /**
     * Calls a tool. A tool the server does not have is an error of the request; a tool that
     * cannot use its arguments, or fails, gives a result that says so.
     *
     * @param array<array-key, mixed> $params
     *
     * @return array<string, mixed>
     *
     * @throws RpcError
     */
    private function call(array $params): array
    {
        $name = $params['name'] ?? null;
        $arguments = $params['arguments'] ?? [];
        $tool = array_find($this->tools, static fn(Tool $tool): bool => $tool->definition()->name === $name);

        if (! is_string($name) || $tool === null) {
            throw RpcError::invalidParams('Unknown tool: ' . (is_string($name) ? $name : 'the call names none'));
        }

        if (! is_array($arguments)) {
            throw RpcError::invalidParams('The arguments of a call are an object.');
        }

        try {
            return $tool->call($arguments)->toArray();
        } catch (NexusException $failure) {
            return ToolResult::failed($failure->getMessage())->toArray();
        }
    }
}
