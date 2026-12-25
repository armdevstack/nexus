<?php

declare(strict_types=1);

use Nexus\Console\Report\Markdown;

it('writes project text as inline code, where GitHub reads nothing in it', function (string $text, string $code): void {
    expect(Markdown::code($text))->toBe($code);
})->with([
    'a name' => ['App\Models\Post', '`App\Models\Post`'],
    'a mention and a link' => ['@team [x](https://example.com) <img src=x>', '`@team [x](https://example.com) <img src=x>`'],
    'backticks inside' => ['a `b` c', '``a `b` c``'],
    'a backtick at the edge' => ['`edge', '`` `edge ``'],
    'a line break' => ["two\nlines", '`two lines`'],
    'a control character' => ["\e[2Jclear", "`\u{241B}[2Jclear`"],
    'a character that reorders text' => ["admin\u{202E}txt.php", "`admin\u{FFFD}txt.php`"],
    'nothing' => ['', '` `'],
]);

it('escapes a pipe in a table cell so the table keeps its columns', function (string $text, string $cell): void {
    expect(Markdown::cell($text))->toBe($cell);
})->with([
    'a pipe' => ['GET /a|b', '`GET /a\|b`'],
    'one backslash before it, which gets another' => ['a' . str_repeat('\\', 1) . '|b', '`a' . str_repeat('\\', 3) . '|b`'],
    'two backslashes before it' => ['a' . str_repeat('\\', 2) . '|b', '`a' . str_repeat('\\', 3) . '|b`'],
]);

it('fences a block with more backticks than any run inside it', function (): void {
    expect(Markdown::block("routes: failed\n```\nmore"))->toBe("````text\nroutes: failed\n```\nmore\n````")
        ->and(Markdown::block('php artisan test', 'shell'))->toBe("```shell\nphp artisan test\n```");
});
