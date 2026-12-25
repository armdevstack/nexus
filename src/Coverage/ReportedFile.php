<?php

declare(strict_types=1);

namespace Nexus\Coverage;

/**
 * A source file the coverage report covers.
 */
final readonly class ReportedFile
{
    /**
     * @param string $path the file relative to the report's source directory, with `/`
     * @param string $href its own report, relative to the report directory
     */
    public function __construct(
        public string $path,
        public string $href,
    ) {}
}
