<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Diagnostics\Doubt;

/**
 * The cast getCasts() gives the key of a model: its key type, which Eloquent casts the key to
 * when the model increments it.
 */
final readonly class KeyCast
{
    /**
     * @param string|null $type the cast, such as `int` or `string`; null when getCasts() gives
     *                          the key none
     * @param Doubt|null $doubt why Nexus cannot tell whether getCasts() gives the key a cast,
     *                          given with the type the cast would be; null when the source
     *                          settles it
     */
    public function __construct(
        public ?string $type = null,
        public ?Doubt $doubt = null,
    ) {}
}
