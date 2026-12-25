<?php

declare(strict_types=1);

namespace Nexus\Php;

use Nexus\Graph\SourceLocation;

/**
 * A property a class declares in its doc comment, such as `@property string $title`, with the
 * type PHPStan and IDEs give it when it is read.
 */
final readonly class DocProperty
{
    /**
     * @param string $declaredBy the class or trait whose doc comment declares it
     * @param string $tag the tag that gives the type, such as `@property-read`
     * @param string|null $type the type reading the property gives, as the tag writes it, such
     *                          as `string|null`; null for a property declared only with
     *                          `@property-write`, which cannot be read
     * @param bool|null $allowsNull whether that type includes null: `null`, `mixed` or a
     *                              nullable type, anywhere in a union; null when the comment
     *                              alone cannot tell ({@see DocNullability})
     * @param SourceLocation $location the line of the tag that gives the type
     */
    public function __construct(
        public string $name,
        public string $declaredBy,
        public string $tag,
        public ?string $type,
        public ?bool $allowsNull,
        public SourceLocation $location,
    ) {}
}
