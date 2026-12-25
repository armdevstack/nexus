<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration;

use Nexus\Graph\SourceLocation;
use Nexus\Project\Project;

/**
 * A migration file of the project, such as
 * `database/migrations/2024_01_10_000000_create_posts_table.php`.
 */
final readonly class MigrationFile
{
    /**
     * @param string $path the path the file is read from
     * @param string $relativePath the path from the project root, as locations show it
     * @param string $name the file name without .php, which names the migration in the graph
     */
    public function __construct(
        public string $path,
        public string $relativePath,
        public string $name,
    ) {}

    /**
     * The migration at a path inside the project.
     */
    public static function in(Project $project, string $path): self
    {
        return new self($path, $project->relativePath($path), basename($path, '.php'));
    }

    /**
     * A line of the file as a location in the graph; a line below 1, which the parser gives
     * when it does not know one, becomes 1.
     */
    public function location(int $line): SourceLocation
    {
        return new SourceLocation($this->relativePath, max($line, 1));
    }
}
