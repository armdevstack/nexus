<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Graph\SourceLocation;

/**
 * The method Eloquent calls to set an attribute, which decides where its value goes: under the
 * attribute's own name, under other names, or nowhere.
 */
final readonly class Mutator
{
    /**
     * @param string $method the mutator with the class or trait that declares it, such as
     *                       `App\Models\Post::setTitleAttribute()`
     * @param SourceLocation $location the line of the method
     * @param string|null $doubt why Nexus cannot tell whether the method is a mutator, a
     *                           sentence to report at the location; null when it is one
     */
    public function __construct(
        public string $method,
        public SourceLocation $location,
        public ?string $doubt = null,
    ) {}
}
