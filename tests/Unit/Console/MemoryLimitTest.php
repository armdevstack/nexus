<?php

declare(strict_types=1);

use Nexus\Console\MemoryLimit;

it('reads a memory limit as PHP does', function (string $value, ?int $bytes): void {
    expect(new MemoryLimit()->bytes($value))->toBe($bytes);
})->with([
    'megabytes' => ['128M', 128 * 1024 * 1024],
    'gigabytes, in lowercase' => ['2g', 2 * 1024 * 1024 * 1024],
    'kilobytes' => ['512K', 512 * 1024],
    'bytes' => ['1048576', 1048576],
    'no limit' => ['-1', null],
]);

it('raises a lower limit, and leaves a higher or no limit alone', function (string $before, string $after): void {
    $kept = (string) ini_get('memory_limit');
    ini_set('memory_limit', $before);

    try {
        new MemoryLimit()->raise();

        expect(ini_get('memory_limit'))->toBe($after);
    } finally {
        ini_set('memory_limit', $kept);
    }
})->with([
    'the default' => ['128M', (string) MemoryLimit::BYTES],
    'a higher limit' => ['2G', '2G'],
    'no limit' => ['-1', '-1'],
]);
