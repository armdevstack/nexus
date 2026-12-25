<?php

declare(strict_types=1);

namespace Nexus\Check;

use Closure;
use Nexus\Project\JsonFile;
use Nexus\Project\UnreadableJson;

/**
 * Reads and writes a baseline as the JSON file a project commits beside its code:
 * `{"version": 1, "findings": [{"check": ..., "file": ..., "subject": ..., "count": 1}]}`.
 * A file too large, nested too deep or shaped otherwise is refused with the reason, since a
 * baseline read wrong would hide findings. A file is written whole or not at all, and a
 * symbolic link in its place is replaced, never followed.
 */
final readonly class BaselineFile
{
    private const int VERSION = 1;

    /**
     * Far more than the findings of any project take: an entry takes some 200 bytes.
     */
    private const int MEBIBYTES = 64;

    /**
     * The nesting of the format as json_decode() counts it: the object, its list of findings,
     * each finding, and the values of a finding.
     */
    private const int DEPTH = 4;

    /**
     * The keys of a finding of the file, each required.
     */
    private const array FINDING_KEYS = ['check', 'file', 'subject', 'count'];

    /**
     * Built on the reader that keeps a hostile file from blocking or filling the memory.
     */
    public function __construct(
        private JsonFile $json,
    ) {}

    /**
     * @throws BaselineFailed when the file cannot be read or holds no baseline
     */
    public function read(string $path): Baseline
    {
        try {
            $data = $this->json->read($path, self::MEBIBYTES, self::DEPTH);
        } catch (UnreadableJson $exception) {
            throw BaselineFailed::unreadable($path, $exception);
        }

        return Baseline::withEntries($this->entries($path, $data));
    }

    /**
     * Writes the baseline in place of the file, through a file beside it that is moved there
     * once it is whole.
     *
     * @throws BaselineFailed
     */
    public function write(string $path, Baseline $baseline): void
    {
        $findings = array_map(static fn(BaselineEntry $entry): array => [
            'check' => $entry->check,
            'file' => $entry->file,
            'subject' => $entry->subject,
            'count' => $entry->count,
        ], $baseline->entries);
        $json = json_encode(
            ['version' => self::VERSION, 'findings' => $findings],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR,
        );
        $temporary = dirname($path) . '/.' . basename($path) . '.' . bin2hex(random_bytes(6)) . '.tmp';
        [$written, $warning] = $this->quietly(static fn(): int|false => file_put_contents($temporary, $json . "\n"));
        [$moved, $warning] = $written === false ? [false, $warning] : $this->quietly(static fn(): bool => rename($temporary, $path));

        if ($moved !== true) {
            $this->quietly(static fn(): bool => is_file($temporary) && unlink($temporary));

            throw BaselineFailed::cannotWrite($path, $warning);
        }
    }

    /**
     * @return list<BaselineEntry>
     *
     * @throws BaselineFailed
     */
    private function entries(string $path, mixed $data): array
    {
        if (! is_array($data) || array_is_list($data) || array_keys($data) !== ['version', 'findings']) {
            throw BaselineFailed::invalid($path, 'it holds no object with a version and findings, in that order');
        }

        if ($data['version'] !== self::VERSION) {
            throw BaselineFailed::invalid($path, 'its version is not ' . self::VERSION);
        }

        if (! is_array($data['findings']) || ! array_is_list($data['findings'])) {
            throw BaselineFailed::invalid($path, 'its findings are not a list');
        }

        return array_map(fn(mixed $finding, int $index): BaselineEntry => $this->entry($path, $finding, $index + 1), $data['findings'], array_keys($data['findings']));
    }

    /**
     * @throws BaselineFailed
     */
    private function entry(string $path, mixed $finding, int $number): BaselineEntry
    {
        if (! is_array($finding) || array_keys($finding) !== self::FINDING_KEYS) {
            throw BaselineFailed::invalid($path, "finding {$number} does not hold a check, a file, a subject and a count, in that order");
        }

        ['check' => $check, 'file' => $file, 'subject' => $subject, 'count' => $count] = $finding;

        if (! is_string($check) || ! is_string($file) || ! is_string($subject) || $check === '' || $file === '' || $subject === '') {
            throw BaselineFailed::invalid($path, "the check, the file or the subject of finding {$number} is not text, or is empty");
        }

        if (! is_int($count) || $count < 1) {
            throw BaselineFailed::invalid($path, "the count of finding {$number} is not a whole number above zero");
        }

        return new BaselineEntry($check, $file, $subject, $count);
    }

    /**
     * @template T
     *
     * @param Closure(): T $operation a file system call
     *
     * @return array{T, string|null} what the call returned, and the warning it gave, if any
     */
    private function quietly(Closure $operation): array
    {
        $warning = null;
        set_error_handler(static function (int $severity, string $message) use (&$warning): bool {
            $warning = $message;

            return true;
        });

        try {
            $result = $operation();
        } finally {
            restore_error_handler();
        }

        return [$result, $warning];
    }
}
