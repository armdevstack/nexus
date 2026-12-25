<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration\Blueprint\Method;

use Nexus\Discovery\Migration\Blueprint\BlueprintCall;
use Nexus\Discovery\Migration\Blueprint\BlueprintMethod;
use Override;

/**
 * Index, engine and comment commands: they do not change tables or columns.
 */
final readonly class IgnoredMethod implements BlueprintMethod
{
    /**
     * The index commands, with their drop and rename forms, and the table options: engine,
     * charset, collation, comment and `temporary()`. An `after()` with a callback is read with
     * the blueprint's other statements; one without adds nothing.
     */
    #[Override]
    public function names(): array
    {
        return [
            'after', 'charset', 'collation', 'comment', 'dropFullText', 'dropIndex', 'dropPrimary',
            'dropSpatialIndex', 'dropUnique', 'dropVectorIndex', 'engine', 'fullText', 'index', 'innoDb',
            'primary', 'rawIndex', 'renameIndex', 'spatialIndex', 'temporary', 'unique', 'vectorIndex',
        ];
    }

    /**
     * None: these commands leave the columns and foreign keys as they are.
     */
    #[Override]
    public function operations(BlueprintCall $call): array
    {
        return [];
    }
}
