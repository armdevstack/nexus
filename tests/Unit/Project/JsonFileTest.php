<?php

declare(strict_types=1);

use Nexus\Project\JsonFile;
use Nexus\Project\UnreadableJson;

/**
 * Writes the content to a file and reads it as JSON with lists in objects in an object at
 * most, or gives the reason it was refused.
 */
function readJsonFile(string $content): mixed
{
    $directory = temporaryDirectory();
    file_put_contents("{$directory}/file.json", $content);

    try {
        return new JsonFile()->read("{$directory}/file.json", 1, 4);
    } catch (UnreadableJson $exception) {
        return $exception->getMessage();
    } finally {
        removeDirectory($directory);
    }
}

it('gives what the file holds, objects as arrays', function (): void {
    expect(readJsonFile('{"check": {"skip": ["a"]}}'))->toBe(['check' => ['skip' => ['a']]]);
});

it('refuses a file nested deeper than it allows', function (): void {
    expect(readJsonFile('{"check": {"skip": [["a"]]}}'))->toBe('it nests deeper than its format');
});

it('refuses a file that is not JSON, with what PHP says is wrong', function (): void {
    // PHP 8.6 adds where the JSON breaks, as "near location 1:11".
    expect(readJsonFile('{"check": '))->toStartWith('it is not valid JSON: syntax error');
});

it('refuses a missing file, a directory and a file larger than it allows, without reading them', function (): void {
    $directory = temporaryDirectory();
    mkdir("{$directory}/directory.json");
    $handle = fopen("{$directory}/large.json", 'w');
    expect($handle)->not->toBeFalse();
    // A sparse file: its size counts, without taking the space.
    ftruncate($handle, 1024 * 1024 + 1);
    fclose($handle);
    symlink("{$directory}/missing.json", "{$directory}/dangling.json");

    $refusal = static function (string $file) use ($directory): string {
        try {
            new JsonFile()->read("{$directory}/{$file}", 1, 3);
        } catch (UnreadableJson $exception) {
            return $exception->getMessage();
        }

        return 'read';
    };

    try {
        expect($refusal('missing.json'))->toBe('there is no such file')
            ->and($refusal('dangling.json'))->toBe('there is no such file')
            ->and($refusal('directory.json'))->toBe('it is not a regular file')
            ->and($refusal('large.json'))->toBe('it is larger than 1 MiB');
    } finally {
        removeDirectory($directory);
    }
});
