<?php

declare(strict_types=1);

namespace Nexus\Laravel;

/**
 * Which key of a relation a column is, in the words of the getters of Eloquent's relations:
 * getForeignKeyName() and getOwnerKeyName() of a BelongsTo, getForeignKeyName() and
 * getLocalKeyName() of a HasOne or a HasMany.
 */
enum RelationKeyKind: string
{
    case Foreign = 'foreign key';
    case Owner = 'owner key';
    case Local = 'local key';
}
