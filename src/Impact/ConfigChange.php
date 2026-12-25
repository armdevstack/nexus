<?php

declare(strict_types=1);

namespace Nexus\Impact;

use Nexus\Graph\SourceLocation;

/**
 * A config value that changed, or a whole config file whose code besides its values changed.
 */
final readonly class ConfigChange
{
    /**
     * @param string $key the key of the value in dot notation, as in `app.timezone`, or the key
     *                    of the file, as in `app`
     * @param SourceLocation $location where the value is set now; for a value removed or a
     *                                 whole file, its first changed line
     */
    public function __construct(
        public string $key,
        public SourceLocation $location,
    ) {}

    /**
     * The change as the first step of a path, as in `config:app.timezone`.
     */
    public function id(): string
    {
        return "config:{$this->key}";
    }
}
