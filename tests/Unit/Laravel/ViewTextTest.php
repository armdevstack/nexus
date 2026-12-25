<?php

declare(strict_types=1);

/**
 * Whether two versions of a view file write the same text, as Nexus compares them.
 */
function writesTheSame(string $path, string $before, string $after): bool
{
    $text = services()->viewText();

    return $text->shown($path, $before) === $text->shown($path, $after);
}

it('tells two versions of a view apart only by what they write', function (string $path, string $before, string $after, bool $same): void {
    expect(writesTheSame($path, $before, $after))->toBe($same);
})->with([
    'a comment changed within its line' => ['page.blade.php', "<h1>Hi</h1> {{-- greeting --}}\n", "<h1>Hi</h1> {{-- the greeting --}}\n", true],
    'a comment line added to HTML' => ['page.blade.php', "<div>\n    <h1>Hi</h1>\n</div>\n", "<div>\n    {{-- greeting --}}\n    <h1>Hi</h1>\n</div>\n", true],
    'HTML indented again' => ['page.blade.php', "<div>\n    <p>One two</p>\n</div>\n", "<div>\n\t\t<p>One\n\t\ttwo</p>\n</div>", true],
    'a space removed between two words' => ['page.blade.php', "<p>One two</p>\n", "<p>Onetwo</p>\n", false],
    'whitespace inside pre' => ['page.blade.php', "<pre>a\n  b</pre>\n", "<pre>a b</pre>\n", false],
    'whitespace inside a script' => ['page.blade.php', "<script>// init\nstart();</script>\n", "<script>// init start();</script>\n", false],
    'a comment inside @verbatim' => ['page.blade.php', "<p>Hi</p>\n@verbatim {{-- shown --}} @endverbatim\n", "<p>Hi</p>\n@verbatim {{-- shown too --}} @endverbatim\n", false],
    'a Blade comment in a PHP view, which prints it' => ['legacy.php', "<p>Hi</p> {{-- note --}}\n", "<p>Hi</p> {{-- other --}}\n", false],
    'a markdown mail indented' => ['invoice.blade.php', "<x-mail::message>\n# Invoice\n\nThanks\n</x-mail::message>\n", "<x-mail::message>\n    # Invoice\n\n    Thanks\n</x-mail::message>\n", false],
    'two paragraphs of a markdown mail merged' => ['invoice.blade.php', "@component('mail::message')\nLine one\n\nLine two\n@endcomponent\n", "@component('mail::message')\nLine one\nLine two\n@endcomponent\n", false],
    'a comment line added to a text mail' => ['plain.blade.php', "Line one\n\nLine two\n", "Line one\n{{-- note --}}\n\nLine two\n", false],
    'a string of a PHP block re-spaced' => ['page.blade.php', "@php \$gap = 'a  b'; @endphp\n<p>{{ \$gap }}</p>\n", "@php \$gap = 'a b'; @endphp\n<p>{{ \$gap }}</p>\n", false],
    'a string of a PHP tag re-spaced' => ['page.php', "<p><?php echo 'a  b'; ?></p>\n", "<p><?php echo 'a b'; ?></p>\n", false],
    'a comment inside a PHP block, which is PHP' => ['page.blade.php', "@php \$note = '{{-- a --}}'; @endphp\n<p>Hi</p>\n", "@php \$note = '{{-- b --}}'; @endphp\n<p>Hi</p>\n", false],
    'a comment changed within a line of a text mail' => ['plain.blade.php', "Total: {{ \$total }} {{-- net --}}\n", "Total: {{ \$total }} {{-- gross --}}\n", true],
]);
