<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\BuiltArray;
use PhpParser\Node\Expr;

/**
 * What a method a resource declares returns, as {@see ResourceMethods} reads it.
 */
final readonly class ResourceMethod
{
    /**
     * @param FieldValue $declared the JSON of the type the method declares, unknown when it
     *                             declares none or one that does not tell, such as `array`
     * @param list<Expr|BuiltArray|null> $returns what each of its return statements gives: how
     *                                            it builds the array, or else the expression;
     *                                            null for one that gives null, as `return;`
     *                                            and the end of the method do
     * @param string $file the file of its code, relative to the project
     * @param list<string> $wrapped the variables that hold what the resource wraps
     */
    public function __construct(
        public FieldValue $declared,
        public array $returns,
        public string $file,
        public array $wrapped,
    ) {}
}
