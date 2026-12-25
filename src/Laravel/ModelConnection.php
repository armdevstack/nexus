<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Diagnostics\Doubt;

/**
 * The database connection a model queries, which config/database.php gives a driver.
 */
final readonly class ModelConnection
{
    /**
     * @param string|null $name the connection the model names; null for the default connection
     * @param Doubt|null $doubt why Nexus cannot tell the connection; null when the source
     *                         settles it
     */
    public function __construct(
        public ?string $name = null,
        public ?Doubt $doubt = null,
    ) {}
}
