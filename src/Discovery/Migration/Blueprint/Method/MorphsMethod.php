<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration\Blueprint\Method;

use Nexus\Discovery\Migration\Blueprint\BlueprintCall;
use Nexus\Discovery\Migration\Blueprint\BlueprintMethod;
use Nexus\Discovery\Migration\Change\PutColumn;
use Nexus\Discovery\Migration\Schema\Column;
use Override;

/**
 * `$table->morphs('commentable')` adds commentable_type and commentable_id.
 */
final readonly class MorphsMethod implements BlueprintMethod
{
    /**
     * Method => [type of the id column, whether both columns are nullable].
     */
    private const array MORPHS = [
        'morphs' => ['unsignedBigInteger', false],
        'nullableMorphs' => ['unsignedBigInteger', true],
        'numericMorphs' => ['unsignedBigInteger', false],
        'nullableNumericMorphs' => ['unsignedBigInteger', true],
        'uuidMorphs' => ['uuid', false],
        'nullableUuidMorphs' => ['uuid', true],
        'ulidMorphs' => ['ulid', false],
        'nullableUlidMorphs' => ['ulid', true],
    ];

    /**
     * `morphs()` and its variants: nullable, numeric, UUID and ULID.
     */
    #[Override]
    public function names(): array
    {
        return array_keys(self::MORPHS);
    }

    /**
     * Puts `<name>_type` as a string and `<name>_id` with the variant's id type, both nullable
     * for the nullable variants. Plain `morphs()` gets an integer id, Laravel's default when
     * the project does not switch morph keys to UUIDs or ULIDs.
     */
    #[Override]
    public function operations(BlueprintCall $call): array
    {
        $morph = self::MORPHS[$call->method] ?? null;
        $name = $morph === null ? null : $call->name(0, 'name');

        if ($name === null) {
            return [];
        }

        [$idType, $isNullable] = $morph;

        return [
            new PutColumn(new Column("{$name}_type", 'string', $isNullable, $call->location)),
            new PutColumn(new Column("{$name}_id", $idType, $isNullable, $call->location)),
        ];
    }
}
