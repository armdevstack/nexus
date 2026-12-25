<?php

declare(strict_types=1);

namespace Nexus\Laravel;

/**
 * The text a view writes, as far as two versions of it can be told apart: the source as Blade
 * compiles it without its comments, and, in a view that writes HTML, each run of whitespace
 * outside `<pre>`, `<textarea>`, `<script>` and `<style>` as one space, as a browser shows it.
 * The PHP of the view keeps its whitespace, which its strings may show, and so does a
 * markdown or text mail, whose whitespace shapes what it shows.
 */
final readonly class ViewText
{
    private const string BLADE_EXTENSION = '.blade.php';

    /**
     * A tag that opens an HTML element.
     */
    private const string HTML_TAG = '/<[a-z][\w-]*[\s\/>]/i';

    /**
     * A mail component, which only a markdown mail uses.
     */
    private const string MAIL_COMPONENT = '/<x-mail::|@component\(\s*[\'"]mail::/';

    /**
     * An element whose whitespace shows, the PHP of a PHP tag or a `@php` block, or else a run
     * of whitespace, which a browser shows as one space.
     */
    private const string WHITESPACE = '/<(pre|textarea|script|style)\b.*?<\/\1\s*>|<\?php\b.*?(?:\?>|\z)|(?-i:' . BladeSource::PHP_BLOCK . ')|\s+/is';

    /**
     * @param BladeSource $source removes the comments as Blade compiles them
     */
    public function __construct(
        private BladeSource $source,
    ) {}

    /**
     * @param string $path the view file, relative to the project root: only a Blade view drops
     *                     its comments
     *
     * @return string the text two versions of the view show alike when they write the same
     */
    public function shown(string $path, string $code): string
    {
        $text = str_ends_with($path, self::BLADE_EXTENSION) ? $this->source->withoutComments($code) : $code;

        if (preg_match(self::HTML_TAG, $text) !== 1 || preg_match(self::MAIL_COMPONENT, $text) === 1) {
            return $text;
        }

        return trim(preg_replace_callback(self::WHITESPACE, static fn(array $match): string => trim($match[0]) === '' ? ' ' : $match[0], $text) ?? $text);
    }
}
