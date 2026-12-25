<?php

declare(strict_types=1);

namespace Nexus\Console\Report;

use Nexus\Console\TerminalText;

/**
 * How the Markdown report writes text from the project, so that GitHub shows it as it is: as
 * code, in which nothing becomes a link, an image, HTML or a mention of a person, with control
 * characters shown as symbols, and without breaking the table or the block around it.
 */
final class Markdown
{
    /**
     * The text as inline code on one line, for a list or a sentence.
     */
    public static function code(string $text): string
    {
        $text = str_replace("\n", ' ', TerminalText::visible($text));

        if ($text === '') {
            return '` `';
        }

        $fence = str_repeat('`', self::longestBacktickRun($text) + 1);
        // A code span that starts or ends with a backtick needs a space against its fence.
        $padding = str_starts_with($text, '`') || str_ends_with($text, '`') ? ' ' : '';

        return "{$fence}{$padding}{$text}{$padding}{$fence}";
    }

    /**
     * The text as inline code in a table cell, where a pipe would end the cell even inside
     * code, so each pipe is escaped. GitHub reads backslashes in pairs before a pipe, so an odd
     * run of them gets one more, which keeps the table whole and shows one backslash too many.
     */
    public static function cell(string $text): string
    {
        return (string) preg_replace_callback(
            '/(\\\\*)\|/',
            static fn(array $match): string => str_repeat('\\', strlen($match[1]) + strlen($match[1]) % 2) . '\\|',
            self::code($text),
        );
    }

    /**
     * The text as a fenced code block, shown line by line without reading anything in it.
     *
     * @param string $language the info string after the opening fence, such as `shell`
     */
    public static function block(string $text, string $language = 'text'): string
    {
        $text = TerminalText::visible($text);
        $fence = str_repeat('`', max(3, self::longestBacktickRun($text) + 1));

        return "{$fence}{$language}\n{$text}\n{$fence}";
    }

    private static function longestBacktickRun(string $text): int
    {
        preg_match_all('/`+/', $text, $runs);

        return array_reduce($runs[0], static fn(int $longest, string $run): int => max($longest, strlen($run)), 0);
    }
}
