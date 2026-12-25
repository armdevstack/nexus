<?php

declare(strict_types=1);

use Nexus\Console\Report\Json;

it('escapes every control character a terminal acts on, and keeps the value', function (): void {
    $value = "app/a\x7Fb\u{9B}31m\u{85}\t\x1B[2J.php";
    $json = Json::encode(['file' => $value]);

    expect(preg_match('/[\x00-\x09\x0B-\x1F\x7F]|\xC2[\x80-\x9F]/', $json))->toBe(0)
        ->and($json)->toContain('a\u007fb\u009b31m\u0085\t\u001b[2J')
        ->and(json_decode($json, true, flags: JSON_THROW_ON_ERROR))->toBe(['file' => $value]);
});

it('escapes the characters that reorder text on screen, and keeps the value', function (): void {
    $value = "app/Models/User\u{202E}php.txt\u{2066}\u{200F}";
    $json = Json::encode(['file' => $value]);

    expect($json)->toContain('User\u202ephp.txt\u2066\u200f')
        ->and(json_decode($json, true, flags: JSON_THROW_ON_ERROR))->toBe(['file' => $value]);
});
