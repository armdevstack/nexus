<?php

declare(strict_types=1);

use Nexus\Project\PathPatterns;

it('matches a file, and every file in a directory at any depth', function (string $file, bool $matches): void {
    expect(new PathPatterns(['app/Legacy', 'app/Models/Post.php'])->matches($file))->toBe($matches);
})->with([
    'the file' => ['app/Models/Post.php', true],
    'a file in the directory' => ['app/Legacy/Order.php', true],
    'a file deeper in the directory' => ['app/Legacy/Billing/Invoice.php', true],
    'a file whose name starts the same' => ['app/Models/Post.php.bak', false],
    'a directory whose name starts the same' => ['app/LegacyTools/Order.php', false],
    'the same name elsewhere' => ['src/app/Legacy/Order.php', false],
]);

it('takes * and ? within one name, never across directories', function (string $file, bool $matches): void {
    expect(new PathPatterns(['app/Models/Archived*.php', 'app/Http/Resources/V?'])->matches($file))->toBe($matches);
})->with([
    '* in a name' => ['app/Models/ArchivedPost.php', true],
    '* that would cross a directory' => ['app/Models/Archived/Post.php', false],
    '? for one character' => ['app/Http/Resources/V1/PostResource.php', true],
    '? for two' => ['app/Http/Resources/V10/PostResource.php', false],
]);

it('takes a backslash as part of a name, never as an escape', function (): void {
    expect(new PathPatterns(['app/a\b.php'])->matches('app/a\b.php'))->toBeTrue()
        ->and(new PathPatterns(['app/a\*.php'])->matches('app/a\x.php'))->toBeTrue()
        ->and(new PathPatterns(['app/a\*.php'])->matches('app/a*.php'))->toBeFalse();
});

it('matches nothing without patterns', function (): void {
    expect(new PathPatterns()->matches('app/Models/Post.php'))->toBeFalse();
});
