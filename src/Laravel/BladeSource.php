<?php

declare(strict_types=1);

namespace Nexus\Laravel;

/**
 * Mirrors how Blade reads the source of a view before it compiles it: it keeps `@verbatim`
 * blocks as written and `@php` blocks as PHP (`BladeCompiler::storeUncompiledBlocks()`), then
 * drops the comments, `{{-- ... --}}`, outside them (`compileComments()`), then compiles the
 * echoes, `{{ }}`, `{{{ }}}` and `{!! !!}`, and the directives of what is left.
 */
final readonly class BladeSource
{
    /**
     * A `@verbatim` block, as `storeVerbatimBlocks()` finds it.
     */
    private const string VERBATIM = '/(?<!@)@verbatim(\s*)(.*?)@endverbatim/s';

    /**
     * A `@php` block, as `storePhpBlocks()` finds it once the verbatim blocks are stored, its
     * statements as `code`: a pattern without delimiters, for patterns that look for it among
     * other parts of a view.
     */
    public const string PHP_BLOCK = '(?<!@)@php(?<code>.*?)@endphp';

    /**
     * Each `@php` block.
     */
    private const string PHP_BLOCKS = '/' . self::PHP_BLOCK . '/s';

    /**
     * A comment, as `compileComments()` finds it.
     */
    private const string COMMENT = '/\{\{--(.*?)--\}\}/s';

    /**
     * An echo not escaped with `@`, as `CompilesEchos` finds it: raw, `{!! !!}`, before
     * escaped, `{{{ }}}`, before regular, `{{ }}`.
     */
    private const string ECHO = '/(?<!@)(?:\{!!\s*(.+?)\s*!!\}|\{\{\{\s*(.+?)\s*\}\}\}|\{\{\s*(.+?)\s*\}\})/s';

    /**
     * @return string the source as Blade compiles its comments: each removed, line breaks and
     *                all, except those inside a `@verbatim` or a `@php` block
     */
    public function withoutComments(string $code): string
    {
        preg_match_all(self::COMMENT, $this->withoutRawBlocks($code), $comments, PREG_OFFSET_CAPTURE);

        foreach (array_reverse($comments[0]) as [$comment, $offset]) {
            $code = substr_replace($code, '', $offset, strlen($comment));
        }

        return $code;
    }

    /**
     * @return string the source Blade compiles directives, echoes and component tags from: each
     *                `@verbatim` block, `@php` block and comment blanked, so the rest keeps its
     *                offsets and lines
     */
    public function markup(string $code): string
    {
        return $this->blanked($this->withoutRawBlocks($code), self::COMMENT);
    }

    /**
     * @return list<BladeCode> the PHP of each `@php` block and of each echo, as Blade compiles
     *                         them, in the order they come
     */
    public function php(string $code): array
    {
        preg_match_all(self::PHP_BLOCKS, $this->blanked($code, self::VERBATIM), $blocks, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        preg_match_all(self::ECHO, $this->markup($code), $echoes, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $found = [
            ...array_map(fn(array $block): BladeCode => new BladeCode($block['code'][0], $this->line($code, $block['code'][1])), $blocks),
            // The group of the kind of echo found is the last one the match holds.
            ...array_map(fn(array $echo): BladeCode => new BladeCode('echo ' . $echo[array_key_last($echo)][0] . ';', $this->line($code, $echo[array_key_last($echo)][1])), $echoes),
        ];
        usort($found, static fn(BladeCode $a, BladeCode $b): int => $a->line <=> $b->line);

        return $found;
    }

    /**
     * @return string the source with each `@verbatim` block, then each `@php` block, blanked,
     *                as Blade stores them before it compiles the rest
     */
    private function withoutRawBlocks(string $code): string
    {
        return $this->blanked($this->blanked($code, self::VERBATIM), self::PHP_BLOCKS);
    }

    /**
     * @param string $pattern matches the parts to blank
     *
     * @return string the source with each match made spaces, its line breaks kept, so the rest
     *                keeps its offsets and lines
     */
    private function blanked(string $code, string $pattern): string
    {
        return preg_replace_callback($pattern, static fn(array $match): string => preg_replace('/[^\n]/', ' ', $match[0]) ?? '', $code) ?? $code;
    }

    private function line(string $code, int $offset): int
    {
        return substr_count($code, "\n", 0, $offset) + 1;
    }
}
