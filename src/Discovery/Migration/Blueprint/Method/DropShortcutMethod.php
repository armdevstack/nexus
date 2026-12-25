<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration\Blueprint\Method;

use Nexus\Discovery\Migration\Blueprint\BlueprintCall;
use Nexus\Discovery\Migration\Blueprint\BlueprintMethod;
use Nexus\Discovery\Migration\Change\DropColumn;
use Override;

/**
 * Drops the columns that a shortcut such as timestamps() or morphs() added.
 */
final readonly class DropShortcutMethod implements BlueprintMethod
{
    /**
     * The drop counterparts of the column shortcuts: `dropTimestamps()`, `dropSoftDeletes()`,
     * their Tz forms, `dropRememberToken()` and `dropMorphs()`.
     */
    #[Override]
    public function names(): array
    {
        return ['dropTimestamps', 'dropTimestampsTz', 'dropSoftDeletes', 'dropSoftDeletesTz', 'dropRememberToken', 'dropMorphs'];
    }

    /**
     * Drops the columns the shortcut added: created_at and updated_at, the soft delete column
     * (deleted_at unless the call names another), remember_token, or `<name>_type` and
     * `<name>_id`.
     */
    #[Override]
    public function operations(BlueprintCall $call): array
    {
        return match ($call->method) {
            'dropTimestamps', 'dropTimestampsTz' => [new DropColumn('created_at', $call->location), new DropColumn('updated_at', $call->location)],
            'dropSoftDeletes', 'dropSoftDeletesTz' => $this->dropColumns($call, $call->name(0, 'column', 'deleted_at'), ''),
            'dropRememberToken' => [new DropColumn('remember_token', $call->location)],
            default => $this->dropMorphs($call),
        };
    }

    /**
     * @return list<DropColumn>
     */
    private function dropMorphs(BlueprintCall $call): array
    {
        $name = $call->name(0, 'name');

        return $name === null ? [] : [...$this->dropColumns($call, $name, '_type'), ...$this->dropColumns($call, $name, '_id')];
    }

    /**
     * @return list<DropColumn>
     */
    private function dropColumns(BlueprintCall $call, ?string $name, string $suffix): array
    {
        return $name === null ? [] : [new DropColumn($name . $suffix, $call->location)];
    }
}
