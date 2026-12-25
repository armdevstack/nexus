<?php

declare(strict_types=1);

use Nexus\Graph\SourceLocation;

it('reads back the location a string names', function (string $location, ?string $expected): void {
    expect(SourceLocation::parse($location)?->__toString())->toBe($expected);
})->with([
    'a file and a line' => ['app/Models/Post.php:12', 'app/Models/Post.php:12'],
    'a path with a colon in it' => ['C:/project/app/Post.php:3', 'C:/project/app/Post.php:3'],
    'no line' => ['app/Models/Post.php', null],
    'a line of zero' => ['app/Models/Post.php:0', null],
    'no file' => [':12', null],
]);
