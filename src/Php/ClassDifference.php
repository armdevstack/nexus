<?php

declare(strict_types=1);

namespace Nexus\Php;

/**
 * How a class differs between two versions of its file.
 */
final readonly class ClassDifference
{
    /**
     * @param string $class fully qualified
     * @param list<string> $methods the methods added or changed, named as declared now
     * @param bool $body whether the declaration, a member other than a method, or the set of
     *                   methods changed, which reaches every method run on the class
     */
    public function __construct(
        public string $class,
        public array $methods,
        public bool $body,
    ) {}
}
