<?php

declare(strict_types=1);

namespace Nexus\Php;

use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassLike;

/**
 * The syntax tree of PHP code, every name resolved, with the classes, traits, interfaces and
 * enums it declares by name, which the parser finds as it resolves the names, so that no
 * reader walks the whole tree again to find a declaration.
 */
final readonly class ParsedCode
{
    /**
     * @param list<Stmt> $statements the statements of the code
     * @param list<ClassLike> $declarations the declarations with a name, wherever the code
     *                                      holds them, in the order it writes them; an
     *                                      anonymous class has none to be found by
     */
    public function __construct(
        public array $statements,
        public array $declarations,
    ) {}
}
