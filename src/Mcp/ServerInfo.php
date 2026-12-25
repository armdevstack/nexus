<?php

declare(strict_types=1);

namespace Nexus\Mcp;

/**
 * What the server tells a client of itself.
 */
final readonly class ServerInfo
{
    /**
     * @param string $name the name programs know the server by
     * @param string $title the name people are shown
     * @param string $instructions how to use the tools together, for the model
     */
    public function __construct(
        public string $name,
        public string $title,
        public string $version,
        public string $instructions,
    ) {}
}
