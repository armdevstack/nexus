<?php

declare(strict_types=1);

namespace Nexus\Php;

use Nexus\Diagnostics\Doubt;

/**
 * The properties a class declares in doc comments, its traits and parents included, and why
 * one may be missing.
 */
final readonly class ClassDocProperties
{
    /**
     * @param array<string, DocProperty> $properties by name, without the `$`: the declaration
     *                                               PHPStan finds first for each
     * @param Doubt|null $doubt why a property may be declared where Nexus could not read it,
     *                         at the doc comment; null when every doc comment was read
     */
    public function __construct(
        public array $properties = [],
        public ?Doubt $doubt = null,
    ) {}

    /**
     * The declaration PHPStan finds first for the property, by its name without the `$`.
     */
    public function find(string $name): ?DocProperty
    {
        return $this->properties[$name] ?? null;
    }
}
