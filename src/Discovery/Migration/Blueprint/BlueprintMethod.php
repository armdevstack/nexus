<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration\Blueprint;

use Nexus\Discovery\Migration\Change\TableOperation;

/**
 * Turns one family of Blueprint methods into table operations. Support for a new Blueprint
 * method is a new implementation, registered in Nexus\Services.
 */
interface BlueprintMethod
{
    /**
     * @return list<string> the Blueprint methods this family handles
     */
    public function names(): array;

    /**
     * The changes the call makes to the table, in the order they apply; none for a call that
     * changes no column or key, and none, after a notice, for one whose names the source does
     * not spell out.
     *
     * @return list<TableOperation>
     */
    public function operations(BlueprintCall $call): array;
}
