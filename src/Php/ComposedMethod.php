<?php

declare(strict_types=1);

namespace Nexus\Php;

use Nexus\Graph\SourceLocation;

/**
 * The declaration PHP runs when a method is called on a class, as PHP composes the class from
 * its own body, the traits it uses and its parents.
 */
final readonly class ComposedMethod
{
    /**
     * @param ClassInfo $part the class or trait that declares the method with a body
     * @param string $name the method's name in that declaration, which differs from the name
     *                     called when an `as` gives the method another name
     * @param int $depth the level of the class's lineage the method was found at: 0 for the
     *                   class itself, 1 for its parent; `self` and `parent` in the method's
     *                   code start from it
     */
    public function __construct(
        public ClassInfo $part,
        public string $name,
        public int $depth,
    ) {}

    /**
     * Where the declaration of the method starts in its class or trait, below the doc comment.
     */
    public function location(): ?SourceLocation
    {
        return $this->part->methodLocation($this->name);
    }
}
