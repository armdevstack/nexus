<?php

declare(strict_types=1);

namespace Nexus\Console;

/**
 * Raises PHP's memory limit for a run, as Composer does. A syntax tree takes far more memory
 * than its source, so a generated class of a few hundred kilobytes needs more than PHP's
 * default 128 MiB, and running out ends the run without a report. The limit is never lowered.
 */
final readonly class MemoryLimit
{
    /**
     * The limit a run is given: room for the syntax trees of large generated files.
     */
    public const int BYTES = 1024 * 1024 * 1024;

    /**
     * Raises the limit to {@see self::BYTES} when PHP's is lower; an unlimited one stays.
     */
    public function raise(): void
    {
        $current = $this->bytes(ini_get('memory_limit'));

        if ($current !== null && $current < self::BYTES) {
            ini_set('memory_limit', (string) self::BYTES);
        }
    }

    /**
     * The limit in bytes, as PHP reads a value such as `128M`; null for no limit.
     */
    public function bytes(string $value): ?int
    {
        $value = trim($value);

        if ($value === '' || $value === '-1') {
            return null;
        }

        $number = (int) $value;
        $unit = strtolower(substr($value, -1));

        return match ($unit) {
            'g' => $number * 1024 * 1024 * 1024,
            'm' => $number * 1024 * 1024,
            'k' => $number * 1024,
            default => $number,
        };
    }
}
