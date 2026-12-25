<?php

declare(strict_types=1);

namespace Nexus\Index;

use Nexus\NexusException;
use Throwable;

/**
 * The index cannot be written or read. The message says why, and says to run `nexus analyze`
 * when that fixes it.
 */
final class IndexFailed extends NexusException
{
    /**
     * @param string|null $reason what the file system said, such as "Permission denied"
     */
    public static function cannotCreateDirectory(string $directory, ?string $reason = null): self
    {
        return new self("Cannot create the index directory {$directory}" . self::because($reason));
    }

    /**
     * @param string|null $reason what the file system said, such as "Permission denied"
     */
    public static function cannotReplace(string $path, ?string $reason = null): self
    {
        return new self("Cannot replace the existing index {$path}" . self::because($reason));
    }

    /**
     * No file is at the path: `analyze` has not written the index yet.
     */
    public static function missing(string $path): self
    {
        return new self("There is no index at {$path}. Run `nexus analyze` first.");
    }

    /**
     * The index was written with another schema version than this version of Nexus reads.
     *
     * @param string $version the schema version the index records, or `unknown` when it
     *                        records none
     */
    public static function incompatible(string $path, string $version): self
    {
        return new self("The index {$path} has schema version {$version}. Run `nexus analyze` again.");
    }

    /**
     * The index holds what Nexus never writes, such as an unknown edge kind or an edge to a
     * missing node.
     *
     * @param string $reason what is wrong, such as the unknown value of a column
     */
    public static function corrupted(string $path, string $reason): self
    {
        return new self("The index {$path} is corrupted: {$reason}");
    }

    /**
     * SQLite failed while the index was written or read, or the attributes of a node could not
     * be encoded as JSON.
     *
     * @param Throwable $previous the failure, whose message the exception repeats
     */
    public static function storage(string $path, Throwable $previous): self
    {
        return new self("Cannot use the index {$path}: {$previous->getMessage()}", previous: $previous);
    }

    /**
     * The reason as a clause, without the name of the PHP function that gave it.
     */
    private static function because(?string $reason): string
    {
        return $reason === null ? '.' : ': ' . preg_replace('/^\w+\([^)]*\): /', '', $reason) . '.';
    }
}
