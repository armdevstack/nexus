<?php

declare(strict_types=1);

namespace Nexus\Project;

use Closure;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Creates, removes and replaces the directories Nexus writes in the project. A symbolic link
 * is removed and never followed, and PHP's warnings become exceptions instead of landing in
 * the middle of a report.
 */
final readonly class Directories
{
    /**
     * Creates the directory and any parent it needs; nothing happens when it exists.
     *
     * @throws DirectoryFailed
     */
    public function create(string $directory): void
    {
        if (is_dir($directory) && ! is_link($directory)) {
            return;
        }

        $this->quietly('create', $directory, static fn(): bool => mkdir($directory, 0o755, true));
    }

    /**
     * Writes the file, replacing one that is there; its directory must exist.
     *
     * @throws DirectoryFailed
     */
    public function write(string $file, string $content): void
    {
        $this->quietly('write', $file, static fn(): bool => file_put_contents($file, $content) !== false);
    }

    /**
     * Removes the directory when it holds nothing; one that holds anything, or a symbolic
     * link, is left as it is.
     *
     * @throws DirectoryFailed
     */
    public function removeIfEmpty(string $directory): void
    {
        if (! is_link($directory) && is_dir($directory) && scandir($directory) === ['.', '..']) {
            $this->quietly('remove', $directory, static fn(): bool => rmdir($directory));
        }
    }

    /**
     * Removes the directory with everything in it; nothing happens when it does not exist. A
     * symbolic link, the directory itself or one inside it, is removed as a link, so nothing
     * outside the directory is touched.
     *
     * @throws DirectoryFailed
     */
    public function remove(string $directory): void
    {
        if (is_link($directory) || is_file($directory)) {
            $this->quietly('remove', $directory, static fn(): bool => unlink($directory));

            return;
        }

        if (! is_dir($directory)) {
            return;
        }

        $entries = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        /** @var SplFileInfo $entry */
        foreach ($entries as $entry) {
            $path = $entry->getPathname();
            $entry->isDir() && ! $entry->isLink()
                ? $this->quietly('remove', $path, static fn(): bool => rmdir($path))
                : $this->quietly('remove', $path, static fn(): bool => unlink($path));
        }

        $this->quietly('remove', $directory, static fn(): bool => rmdir($directory));
    }

    /**
     * Puts the directory $new where $current is, removing $current, which may not exist. The
     * old directory is moved aside before the new one takes its place, so a reader finds one
     * of them whole, never a mix of both.
     *
     * @throws DirectoryFailed
     */
    public function replace(string $current, string $new): void
    {
        $aside = "{$current}.old";
        $this->remove($aside);

        if (file_exists($current) || is_link($current)) {
            $this->quietly('move aside', $current, static fn(): bool => rename($current, $aside));
        }

        try {
            $this->quietly('move into place', $new, static fn(): bool => rename($new, $current));
        } catch (DirectoryFailed $failed) {
            if (is_dir($aside)) {
                $this->quietly('move back', $aside, static fn(): bool => rename($aside, $current));
            }

            throw $failed;
        }

        $this->remove($aside);
    }

    /**
     * @param Closure(): bool $operation a file system call that returns false on failure
     *
     * @throws DirectoryFailed when it fails, with the warning PHP gave
     */
    private function quietly(string $action, string $path, Closure $operation): void
    {
        $warning = null;
        set_error_handler(static function (int $severity, string $message) use (&$warning): bool {
            $warning = $message;

            return true;
        });

        try {
            $done = $operation();
        } finally {
            restore_error_handler();
        }

        if (! $done) {
            throw DirectoryFailed::because($action, $path, $warning);
        }
    }
}
