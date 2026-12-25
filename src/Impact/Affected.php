<?php

declare(strict_types=1);

namespace Nexus\Impact;

use Nexus\Graph\Confidence;
use Nexus\Graph\Node;
use Nexus\Graph\SourceLocation;

/**
 * A graph node a change can affect, with the way the change reaches it.
 */
final readonly class Affected
{
    /**
     * @param Confidence $confidence the weakest step of the path
     * @param list<string> $path the changed code (`code:Class::method`, `code:Class`) or changed
     *                           node first, then the id of each node on the way, this node last
     * @param SourceLocation $evidence the first changed line the path starts from
     */
    public function __construct(
        public Node $node,
        public Confidence $confidence,
        public array $path,
        public SourceLocation $evidence,
    ) {}

    /**
     * @return self the node the next step reaches, through a relation of the given confidence
     */
    public function then(Node $node, Confidence $step): self
    {
        return new self($node, $this->confidence->and($step), [...$this->path, $node->id->value], $this->evidence);
    }

    /**
     * A stronger path wins; between two paths of the same confidence, the shorter one.
     */
    public function isBetterThan(self $other): bool
    {
        return $this->confidence->isStrongerThan($other->confidence)
            || ($this->confidence === $other->confidence && count($this->path) < count($other->path));
    }
}
