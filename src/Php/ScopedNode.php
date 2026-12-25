<?php

declare(strict_types=1);

namespace Nexus\Php;

use PhpParser\Node;

/**
 * A node of the code with the scope of the code it is in, which tells what its variables hold.
 */
final readonly class ScopedNode
{
    /**
     * @param FunctionScope $scope the scope of the function, method or closure around the node,
     *                             or of the top of the file
     */
    public function __construct(
        public Node $node,
        public FunctionScope $scope,
    ) {}
}
