<?php

declare(strict_types=1);

namespace Nexus\Php;

/**
 * What the code of a file does: each class, trait, interface and enum it declares, and the
 * code outside them.
 */
final readonly class FileShape
{
    /**
     * @param array<string, ClassShape> $classes by lowercase fully qualified name
     * @param string $outside the code outside the classes, without imports, which change
     *                        nothing by themselves: the names they resolve are in the classes
     */
    public function __construct(
        public array $classes = [],
        public string $outside = '',
    ) {}

    /**
     * @return ClassShape|null the class, trait, interface or enum the file declares under the
     *                         name, compared without regard to case; null when the file does
     *                         not declare it
     */
    public function class(string $name): ?ClassShape
    {
        return $this->classes[strtolower($name)] ?? null;
    }

    /**
     * Whether a class, trait, interface or enum of the earlier version is no longer declared
     * here.
     */
    public function lostClassOf(self $before): bool
    {
        return array_diff_key($before->classes, $this->classes) !== [];
    }
}
