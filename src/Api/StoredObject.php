<?php

declare(strict_types=1);

namespace Nexus\Api;

/**
 * The object an attribute of a model holds once Eloquent casts what its table stores, as far
 * as it decides the JSON of its members: a date, or a case of an enum of the project.
 */
final readonly class StoredObject
{
    /**
     * @param string|null $enum the enum, for a case of one; null for a date
     * @param string|null $backing the type of the values of the enum, `int` or `string`; null
     *                             for a date and for a pure enum
     * @param bool $nullable whether the attribute may be null in place of the object
     */
    private function __construct(
        public ?string $enum,
        public ?string $backing,
        public bool $nullable,
    ) {}

    /**
     * A date, as Eloquent casts a date or a timestamp to Carbon.
     */
    public static function date(bool $nullable): self
    {
        return new self(null, null, $nullable);
    }

    /**
     * A case of the enum.
     *
     * @param string|null $backing `int` or `string`; null for a pure enum
     */
    public static function enum(string $enum, ?string $backing, bool $nullable): self
    {
        return new self($enum, $backing, $nullable);
    }
}
