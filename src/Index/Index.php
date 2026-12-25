<?php

declare(strict_types=1);

namespace Nexus\Index;

use Nexus\Graph\Graph;

/**
 * Persistent storage of a project graph, written by `analyze` and read by later commands.
 */
interface Index
{
    /**
     * Stores the graph at the path, in place of the index there; a write that fails keeps the
     * previous index.
     *
     * @param array<string, string> $metadata facts about the run stored beside the graph, such
     *                                        as `nexus_version` and `project_root`
     *
     * @throws IndexFailed when the index cannot be written or put in place
     */
    public function write(Graph $graph, string $path, array $metadata = []): void;

    /**
     * Reads back the graph a write stored at the path.
     *
     * @throws IndexFailed when there is no index at the path, or it cannot be read as one of
     *                     this version of Nexus
     */
    public function read(string $path): Graph;
}
