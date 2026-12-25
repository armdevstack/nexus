<?php

declare(strict_types=1);

namespace Nexus\Php;

/**
 * What the code tells of the class of an object: the very classes it is, as `new`, a static
 * call, `$this` or a query that finds it say, and the types it is declared with, as a
 * parameter, a property or a request to the service container states them, which any class
 * of the type may fill.
 */
final readonly class ObjectTypes
{
    /**
     * @param list<string> $exact the classes the object is, as the code names them
     * @param list<string> $declared the types it is declared with
     */
    public function __construct(
        public array $exact = [],
        public array $declared = [],
    ) {}

    /**
     * The types of an object the code tells nothing of.
     */
    public static function unknown(): self
    {
        return new self();
    }

    /**
     * @param list<string> $classes the very classes the object is
     */
    public static function exactly(array $classes): self
    {
        return new self($classes);
    }

    /**
     * @param list<string> $types the types the object is declared with
     */
    public static function declaredAs(array $types): self
    {
        return new self([], $types);
    }

    /**
     * The types of an object that may be any of these objects: every class each is, and every
     * type each is declared with.
     */
    public function with(self ...$others): self
    {
        $all = [$this, ...$others];

        return new self(
            array_values(array_unique(array_merge(...array_map(static fn(self $types): array => $types->exact, $all)))),
            array_values(array_unique(array_merge(...array_map(static fn(self $types): array => $types->declared, $all)))),
        );
    }
}
