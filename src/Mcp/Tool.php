<?php

declare(strict_types=1);

namespace Nexus\Mcp;

/**
 * Something a client of the server can call: a coding agent reads its definition to learn
 * what it does and what it takes, and calls it by name.
 */
interface Tool
{
    /**
     * What the tool is called, what it does and what it takes, as the client lists it.
     */
    public function definition(): ToolDefinition;

    /**
     * Runs the tool.
     *
     * @param array<array-key, mixed> $arguments what the client passed, by name, not yet
     *                                           checked
     *
     * @throws InvalidArguments when the arguments are not what the tool takes
     */
    public function call(array $arguments): ToolResult;
}
