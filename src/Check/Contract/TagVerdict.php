<?php

declare(strict_types=1);

namespace Nexus\Check\Contract;

use Nexus\Diagnostics\Doubt;
use Nexus\Graph\Node;
use Nexus\Php\DocProperty;

/**
 * What the `@property` tags of a class say about one nullable column: the tag that declares it
 * never null, or why Nexus cannot tell. One of the two is set.
 */
final readonly class TagVerdict
{
    /**
     * @param Node $column the nullable column
     * @param DocProperty|null $neverNull the tag that declares the column never null
     * @param Doubt|null $doubt why Nexus cannot tell whether a tag does
     */
    public function __construct(
        public Node $column,
        public ?DocProperty $neverNull = null,
        public ?Doubt $doubt = null,
    ) {}
}
