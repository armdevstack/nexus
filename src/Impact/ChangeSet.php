<?php

declare(strict_types=1);

namespace Nexus\Impact;

/**
 * What a diff changed, placed in the code and the graph of the project.
 */
final readonly class ChangeSet
{
    /**
     * @param list<CodeChange> $code changes in project classes, one per method or class, sorted
     * @param list<NodeChange> $nodes changes in files of graph nodes, sorted
     * @param list<string> $unplaced changed files Nexus cannot place yet, sorted
     * @param list<string> $cosmetic PHP files whose changes do not change what the code does,
     *                              such as comments, layout and unused imports, sorted
     * @param list<ConfigChange> $config changed config values, sorted by key
     * @param list<ViewChange> $views changed views, sorted by name
     */
    public function __construct(
        public array $code = [],
        public array $nodes = [],
        public array $unplaced = [],
        public array $cosmetic = [],
        public array $config = [],
        public array $views = [],
    ) {}

    /**
     * Whether any change can alter what the project does, as far as Nexus can tell.
     */
    public function changesCode(): bool
    {
        return $this->code !== [] || $this->nodes !== [] || $this->unplaced !== [] || $this->config !== [] || $this->views !== [];
    }
}
