<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Graph\SourceLocation;

/**
 * An attribute code names, such as an entry of `$fillable` or a read in an API resource, with
 * the class or trait whose code names it and the line.
 */
final readonly class NamedAttribute
{
    /**
     * @param string $name the attribute as the code names it, such as `title` or, in
     *                     `$fillable`, the JSON path `options->theme`
     * @param string $declaredBy the class or trait whose code names it
     * @param SourceLocation $location the entry of the property, the call that adds it, such
     *                                 as mergeFillable(), or the first read
     */
    public function __construct(
        public string $name,
        public string $declaredBy,
        public SourceLocation $location,
    ) {}

    /**
     * The column the attribute writes when it is set without a mutator or a cast class:
     * setAttribute() writes a JSON path into the column before its first `->`.
     */
    public function column(): string
    {
        return explode('->', $this->name, 2)[0];
    }
}
