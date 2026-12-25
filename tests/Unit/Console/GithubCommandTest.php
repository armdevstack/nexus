<?php

declare(strict_types=1);

use Nexus\Console\Report\GithubCommand;

it('writes an annotation on a line of a file', function (): void {
    expect(GithubCommand::error(['file' => 'app/Models/Post.php', 'line' => 9, 'title' => 'nullable-column-accessor'], 'posts.title is nullable.'))
        ->toBe('::error file=app/Models/Post.php,line=9,title=nullable-column-accessor::posts.title is nullable.')
        ->and(GithubCommand::warning([], 'Routes were not collected.'))->toBe('::warning::Routes were not collected.')
        ->and(GithubCommand::notice(['title' => 'classes'], 'A file does not parse.'))->toBe('::notice title=classes::A file does not parse.');
});

it('keeps a message from the project on its line, so that it cannot start a command of its own', function (): void {
    expect(GithubCommand::error([], "100% fails\r\n::add-mask::secret\n::stop-commands::token"))
        ->toBe('::error::100%25 fails%0A::add-mask::secret%0A::stop-commands::token');
});

it('keeps a property from the project inside its property', function (): void {
    expect(GithubCommand::notice(['file' => "app/a,line=1:b%.php\n", 'title' => 'x'], 'y'))
        ->toBe('::notice file=app/a%2Cline=1%3Ab%25.php%0A,title=x::y');
});

it('shows control characters and the characters that reorder text instead of sending them', function (): void {
    expect(GithubCommand::error(['title' => "\e[31m"], "posts\u{202E}txt.php\e]0;title\x07"))
        ->toBe("::error title=\u{241B}[31m::posts\u{FFFD}txt.php\u{241B}]0;title\u{2407}");
});
