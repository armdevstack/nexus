<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Graph\SourceLocation;

/**
 * What one binding tells Laravel's service container to build for a name.
 */
final readonly class Binding
{
    /**
     * @param string|null $name what the binding is asked for by: a class, an interface or
     *                          another name; null when the code builds it at runtime
     * @param bool $isClass whether the code names a class or an interface, as `Billing::class`
     * @param list<string> $concretes the classes and names the container builds or resolves in
     *                                its place
     * @param bool $isRead whether Nexus read everything the container may build for it
     */
    public function __construct(
        public ?string $name,
        public bool $isClass,
        public array $concretes,
        public bool $isRead,
        public SourceLocation $location,
    ) {}
}
