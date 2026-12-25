<?php

declare(strict_types=1);

namespace Nexus\Mcp;

use Nexus\NexusException;

/**
 * A request the server cannot serve, answered with a JSON-RPC error: a message that is no
 * request, a method or a tool the server does not have, or a protocol version it does not
 * speak. A tool that fails is no such error; its result says so.
 */
final class RpcError extends NexusException
{
    /**
     * @param array<string, mixed>|null $data what the error carries beside its message
     */
    private function __construct(
        string $message,
        public readonly int $rpcCode,
        public readonly ?array $data = null,
    ) {
        parent::__construct($message);
    }

    /**
     * A line that is no JSON.
     */
    public static function parseError(): self
    {
        return new self('Parse error', -32700);
    }

    /**
     * JSON that is no request: no object with a method, or an id that is no text or integer.
     */
    public static function invalidRequest(string $reason): self
    {
        return new self("Invalid request: {$reason}", -32600);
    }

    /**
     * A method the server does not have.
     */
    public static function methodNotFound(string $method): self
    {
        return new self("Method not found: {$method}", -32601);
    }

    /**
     * Parameters the method cannot use, such as a tool the server does not have.
     */
    public static function invalidParams(string $reason): self
    {
        return new self($reason, -32602);
    }

    /**
     * A fault of the server itself as it served the request, which the client is told so that
     * it does not wait for an answer.
     */
    public static function internal(string $fault): self
    {
        return new self("Internal error: {$fault}", -32603);
    }

    /**
     * A protocol version the server does not speak, with those it does.
     *
     * @param list<string> $supported
     */
    public static function unsupportedVersion(string $requested, array $supported): self
    {
        return new self('Unsupported protocol version', -32022, ['supported' => $supported, 'requested' => $requested]);
    }

    /**
     * The error as a JSON-RPC response carries it.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $error = ['code' => $this->rpcCode, 'message' => $this->getMessage()];

        return $this->data === null ? $error : [...$error, 'data' => $this->data];
    }
}
