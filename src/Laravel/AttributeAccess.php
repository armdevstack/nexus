<?php

declare(strict_types=1);

namespace Nexus\Laravel;

/**
 * Which way an attribute goes through the model: read from it, written to it and saved,
 * inserted with a new model as its default, set as a timestamp when the model is saved, or
 * named in every query of the model. The value is the verb the doubts of {@see AttributeHandling} use.
 */
enum AttributeAccess: string
{
    case Read = 'reads';
    case Write = 'writes';
    case Insert = 'inserts';
    case Stamp = 'stamps';
    case Query = 'queries';

    /**
     * The methods of Model and its concerns that the attribute goes through this way, so that a
     * model declaring one of them may change where it goes.
     *
     * @return list<string>
     */
    public function methods(): array
    {
        return match ($this) {
            self::Read => [
                '__get', 'getAttribute', 'hasAttribute', 'throwMissingAttributeExceptionIfApplicable', 'getAttributeValue', 'getAttributeFromArray', 'getAttributes',
                'transformModelValue', 'castAttribute', 'getCasts', 'getCastType', 'hasCast',
                'mutateAttribute', 'mutateAttributeMarkedAttribute', 'hasGetMutator', 'hasAttributeMutator',
                'hasAttributeGetMutator', 'getClassCastableAttributeValue', 'getEnumCastableAttributeValue',
                'isClassCastable', 'isEnumCastable',
            ],
            self::Write => [
                '__set', 'setAttribute', 'fill', 'forceFill', 'fillableFromArray', 'isFillable', 'getFillable',
                'isGuarded', 'totallyGuarded', 'hasSetMutator', 'hasAttributeSetMutator', 'setMutatedAttributeValue',
                'setAttributeMarkedMutatedAttributeValue', 'setClassCastableAttribute', 'setEnumCastableAttribute',
                'fillJsonAttribute', 'getCasts', 'isClassCastable', 'isEnumCastable', 'update', 'save',
                'performInsert', 'performUpdate', 'getAttributes', 'getAttributesForInsert', 'getDirty',
                'getDirtyForUpdate',
            ],
            self::Insert => ['save', 'performInsert', 'getAttributes', 'getAttributesForInsert', 'setRawAttributes'],
            self::Stamp => [
                'save', 'performInsert', 'performUpdate', 'getAttributes', 'getAttributesForInsert', 'getDirty',
                'getDirtyForUpdate', 'usesTimestamps', 'updateTimestamps', 'initializeHasTimestamps', 'getCreatedAtColumn',
                'getUpdatedAtColumn', 'setCreatedAt', 'setUpdatedAt',
            ],
            self::Query => [
                'newQuery', 'newModelQuery', 'newQueryWithoutScopes', 'newEloquentBuilder', 'registerGlobalScopes',
                'qualifyColumn', 'bootSoftDeletes', 'initializeSoftDeletes', 'getDeletedAtColumn',
                'getQualifiedDeletedAtColumn',
            ],
        };
    }
}
