<?php

declare(strict_types=1);

namespace Nexus\Api;

/**
 * What a change does to the contract of a resource, by the name the reports give it.
 */
enum ContractChangeKind: string
{
    case ResourceRemoved = 'resource-removed';
    case FieldRemoved = 'field-removed';
    case FieldOptional = 'field-optional';
    case TypeChanged = 'type-changed';
    case Untold = 'untold';
    case TypeNarrowed = 'type-narrowed';
    case FieldAdded = 'field-added';
    case OptionalFieldRemoved = 'optional-field-removed';
    case ResourceAdded = 'resource-added';

    /**
     * Whether the change breaks a client of the contract before: a resource gone, a field the
     * JSON always had gone or no longer always there, or a field that may hold JSON it could
     * not before. Nexus does not say a change it cannot tell breaks.
     */
    public function breaks(): bool
    {
        return match ($this) {
            self::ResourceRemoved, self::FieldRemoved, self::FieldOptional, self::TypeChanged => true,
            self::Untold, self::TypeNarrowed, self::FieldAdded, self::OptionalFieldRemoved, self::ResourceAdded => false,
        };
    }

    /**
     * Whether the change takes a resource or a field away, so that the place of the change
     * is one in the code of the base, not of the project as it is.
     */
    public function removes(): bool
    {
        return match ($this) {
            self::ResourceRemoved, self::FieldRemoved, self::OptionalFieldRemoved => true,
            self::FieldOptional, self::TypeChanged, self::Untold, self::TypeNarrowed, self::FieldAdded, self::ResourceAdded => false,
        };
    }
}
