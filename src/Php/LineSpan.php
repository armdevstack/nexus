<?php

declare(strict_types=1);

namespace Nexus\Php;

use PhpParser\Node;

/**
 * The lines of a declaration, both ends included, with the comments written just above it.
 */
final readonly class LineSpan
{
    /**
     * @var int the line the declaration itself starts on, below its comments
     */
    public int $declaredAt;

    /**
     * @param int $start the first line: that of the first comment above the declaration, if any
     * @param int $end the last line
     * @param int|null $declaredAt the line the declaration starts on, when comments come first
     */
    public function __construct(
        public int $start,
        public int $end,
        ?int $declaredAt = null,
    ) {
        $this->declaredAt = $declaredAt ?? $start;
    }

    /**
     * The lines of the node, from the first comment written above it to its last line.
     */
    public static function of(Node $node): self
    {
        $comments = $node->getComments();

        return new self($comments === [] ? $node->getStartLine() : $comments[0]->getStartLine(), $node->getEndLine(), $node->getStartLine());
    }

    /**
     * Whether the line falls in the span, the lines of its comments included.
     */
    public function contains(int $line): bool
    {
        return $line >= $this->start && $line <= $this->end;
    }
}
