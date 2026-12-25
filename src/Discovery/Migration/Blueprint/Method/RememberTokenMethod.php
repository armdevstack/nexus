<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration\Blueprint\Method;

use Nexus\Discovery\Migration\Blueprint\BlueprintCall;
use Nexus\Discovery\Migration\Blueprint\BlueprintMethod;
use Nexus\Discovery\Migration\Change\PutColumn;
use Nexus\Discovery\Migration\Schema\Column;
use Override;

/**
 * `$table->rememberToken()` adds remember_token, a nullable string.
 */
final readonly class RememberTokenMethod implements BlueprintMethod
{
    /**
     * `rememberToken()`, which adds the column where Laravel keeps a user's "remember me"
     * token.
     */
    #[Override]
    public function names(): array
    {
        return ['rememberToken'];
    }

    /**
     * Puts remember_token as a nullable string, as Laravel's
     * `string('remember_token', 100)->nullable()` does.
     */
    #[Override]
    public function operations(BlueprintCall $call): array
    {
        return [new PutColumn(new Column('remember_token', 'string', true, $call->location))];
    }
}
