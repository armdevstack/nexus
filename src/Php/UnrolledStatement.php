<?php

declare(strict_types=1);

namespace Nexus\Php;

use PhpParser\Node\Stmt;

/**
 * A statement as it runs once: inside a foreach over a known array, there is one for each
 * entry, with the loop variables set.
 */
final readonly class UnrolledStatement
{
    /**
     * @param KnownValues $values what the variables hold when the statement runs
     */
    public function __construct(
        public Stmt $statement,
        public KnownValues $values,
    ) {}
}
