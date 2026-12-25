<?php

declare(strict_types=1);

namespace Nexus\Impact\Diff;

/**
 * How one file changed, in lines of the file as it is now.
 */
final readonly class FileChange
{
    /**
     * @param string $path the file relative to the project; for a deleted file, where it was
     * @param list<Hunk> $hunks the changed regions, in the order of the file
     * @param string|null $oldPath where a renamed file was
     * @param bool $binary whether git compared the file as binary, so its changes have no hunks
     */
    public function __construct(
        public string $path,
        public FileStatus $status,
        public array $hunks = [],
        public ?string $oldPath = null,
        public bool $binary = false,
    ) {}

    /**
     * @param string $current the file as it is now
     *
     * @return string|null the file as it was before the change, rebuilt from the lines each hunk
     *                     replaced; null when the hunks do not fit the file, because it changed
     *                     again since the diff
     */
    public function undo(string $current): ?string
    {
        $lines = preg_split('/(?<=\n)/', $current, flags: PREG_SPLIT_NO_EMPTY);
        $lines = $lines === false ? [] : $lines;

        foreach (array_reverse($this->hunks) as $hunk) {
            $offset = $hunk->count === 0 ? $hunk->start : $hunk->start - 1;

            if ($offset < 0 || $offset + $hunk->count > count($lines)) {
                return null;
            }

            array_splice($lines, $offset, $hunk->count, array_map(static fn(string $line): string => "{$line}\n", $hunk->replaced));
        }

        return implode('', $lines);
    }
}
