<?php

declare(strict_types=1);

namespace Nexus\Impact\Diff;

/**
 * The change of one file while its part of a diff is being read.
 */
final class DiffFile
{
    private ?string $oldPath;

    private ?string $newPath;

    private FileStatus $status = FileStatus::Modified;

    private bool $binary = false;

    /**
     * @var list<Hunk>
     */
    private array $hunks = [];

    /**
     * @param string|null $path the path of the `diff --git` line, when it can be read
     */
    public function __construct(?string $path)
    {
        $this->oldPath = $path;
        $this->newPath = $path;
    }

    /**
     * Reads a line of the header git writes before the hunks: whether the file is new, deleted
     * or moved, its paths, and whether git compared it as binary. Other lines, such as `index`
     * or a mode change, are ignored.
     */
    public function readHeader(string $line): void
    {
        if (str_starts_with($line, 'new file mode ')) {
            $this->status = FileStatus::Added;
        } elseif (str_starts_with($line, 'deleted file mode ')) {
            $this->status = FileStatus::Deleted;
        } elseif (str_starts_with($line, 'rename from ')) {
            $this->status = FileStatus::Renamed;
            $this->oldPath = self::path(substr($line, strlen('rename from ')), '');
        } elseif (str_starts_with($line, 'rename to ')) {
            $this->newPath = self::path(substr($line, strlen('rename to ')), '');
        } elseif (str_starts_with($line, '--- ')) {
            $this->oldPath = self::path(substr($line, 4), 'a/');
        } elseif (str_starts_with($line, '+++ ')) {
            $this->newPath = self::path(substr($line, 4), 'b/');
        } elseif (str_starts_with($line, 'Binary files ') && str_ends_with($line, ' differ')) {
            $this->binary = true;
        }
    }

    /**
     * Adds the next changed region, in the order of the diff.
     */
    public function addHunk(Hunk $hunk): void
    {
        $this->hunks[] = $hunk;
    }

    /**
     * The change as read: at the new path, or where a deleted file was, with the old path of a
     * moved file; null when no line of its part names the file.
     */
    public function change(): ?FileChange
    {
        $path = $this->newPath ?? $this->oldPath;

        if ($path === null) {
            return null;
        }

        return new FileChange($path, $this->status, $this->hunks, $this->status === FileStatus::Renamed ? $this->oldPath : null, $this->binary);
    }

    /**
     * @return string|null the path without its side prefix, unquoted; null for /dev/null
     */
    private static function path(string $value, string $prefix): ?string
    {
        $value = rtrim($value, "\t");

        if ($value === '/dev/null') {
            return null;
        }

        if (str_starts_with($value, '"') && str_ends_with($value, '"')) {
            $value = stripcslashes(substr($value, 1, -1));
        }

        return $prefix !== '' && str_starts_with($value, $prefix) ? substr($value, strlen($prefix)) : $value;
    }
}
