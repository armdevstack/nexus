<?php

declare(strict_types=1);

namespace Nexus\Impact\Diff;

/**
 * Reads the output of `git diff` into file changes. The lines of each hunk are read by the
 * counts in its header, so file content that looks like a header cannot be mistaken for one.
 */
final readonly class UnifiedDiff
{
    private const string HUNK = '/^@@ -(\d+)(?:,(\d+))? \+(\d+)(?:,(\d+))? @@/';

    private const string QUOTED_PATHS = '/^"a\/((?:[^"\\\\]|\\\\.)*)" "b\/((?:[^"\\\\]|\\\\.)*)"$/';

    /**
     * @return list<FileChange> in the order of the diff
     */
    public function parse(string $diff): array
    {
        $changes = [];
        $file = null;
        // A line keeps its carriage return: it is part of the content of a CRLF file.
        $lines = explode("\n", $diff);

        for ($index = 0; $index < count($lines); $index++) {
            $line = $lines[$index];

            if (str_starts_with($line, 'diff --git ')) {
                $changes[] = $file;
                $file = new DiffFile($this->pathFromCommand(substr($line, strlen('diff --git '))));
            } elseif ($file !== null && preg_match(self::HUNK, $line, $header) === 1) {
                $added = $this->count($header[4] ?? '');
                [$index, $replaced] = $this->readHunk($lines, $index, $this->count($header[2]), $added);
                $file->addHunk(new Hunk((int) $header[3], $added, $replaced));
            } elseif ($file !== null) {
                $file->readHeader($line);
            }
        }

        $changes[] = $file;

        return array_values(array_filter(array_map(static fn(?DiffFile $file): ?FileChange => $file?->change(), $changes)));
    }

    private function count(string $count): int
    {
        return $count === '' ? 1 : (int) $count;
    }

    /**
     * @param list<string> $lines
     * @param int $index the index of the hunk header
     *
     * @return array{int, list<string>} the index of the last line of the hunk, counting the
     *                                  "\ No newline at end of file" markers git writes after
     *                                  the last line of either side; and the lines of the old
     *                                  side
     */
    private function readHunk(array $lines, int $index, int $removed, int $added): array
    {
        $replaced = [];

        while (true) {
            $marker = substr($lines[$index + 1] ?? '', 0, 1);
            $belongs = match ($marker) {
                '-' => $removed > 0,
                '+' => $added > 0,
                ' ' => $removed > 0 && $added > 0,
                '\\' => true,
                default => false,
            };

            if (! $belongs) {
                return [$index, $replaced];
            }

            $index++;

            if ($marker === '-' || $marker === ' ') {
                $replaced[] = substr($lines[$index], 1);
            }

            $removed -= $marker === '-' || $marker === ' ' ? 1 : 0;
            $added -= $marker === '+' || $marker === ' ' ? 1 : 0;
        }
    }

    /**
     * @return string|null the path of "a/<path> b/<path>" when both sides name the same file,
     *                     each side quoted with C escapes when git quotes the path
     */
    private function pathFromCommand(string $paths): ?string
    {
        if (preg_match(self::QUOTED_PATHS, $paths, $quoted) === 1) {
            return $quoted[1] === $quoted[2] ? stripcslashes($quoted[1]) : null;
        }

        $length = intdiv(strlen($paths) - strlen('a/ b/'), 2);
        $path = substr($paths, 2, max(0, $length));

        return $paths === "a/{$path} b/{$path}" ? $path : null;
    }
}
