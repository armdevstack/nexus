<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Graph\SourceLocation;
use PhpParser\Node\ComplexType;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;

/**
 * The accessor Eloquent calls to read an attribute of a model, with what its function declares
 * for the value it receives from the database and for the value it gives.
 */
final readonly class Accessor
{
    /**
     * @param string $method the accessor with the class or trait that declares it, such as
     *                       `App\Models\Post::title()`
     * @param SourceLocation $location the function that receives the value: the
     *                                 `get...Attribute()` method, or the getter the method
     *                                 makes its Attribute with
     * @param string|null $valueType the type the function declares for the value, as the source
     *                               writes it; null when it declares none or takes no value
     * @param bool $rejectsNull whether PHP throws a TypeError when the function receives null
     * @param Identifier|Name|ComplexType|null $returns the type the function declares it
     *                                                 returns, its names resolved; null when
     *                                                 it declares none
     * @param string|null $doubt why Nexus cannot tell what the function takes, a sentence to
     *                           report at the location; null when the source settles it
     */
    public function __construct(
        public string $method,
        public SourceLocation $location,
        public ?string $valueType = null,
        public bool $rejectsNull = false,
        public Identifier|Name|ComplexType|null $returns = null,
        public ?string $doubt = null,
    ) {}
}
