<?php

declare(strict_types=1);

namespace Nexus\Php;

use PhpToken;

/**
 * The tokens of PHP source that run, as opposed to whitespace and comments. Two sources with
 * the same code tokens behave the same.
 */
final class CodeTokens
{
    private const array IGNORED = [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT];

    private const array TAGS = [T_OPEN_TAG, T_CLOSE_TAG];

    /**
     * @return list<string> each token that runs as its kind and text; the open and close tags
     *                      without the whitespace they swallow
     */
    public static function of(string $source): array
    {
        $tokens = [];

        foreach (self::tokenize($source) as $token) {
            $tokens[] = "{$token->id}:" . (in_array($token->id, self::TAGS, true) ? trim($token->text) : $token->text);
        }

        return $tokens;
    }

    /**
     * @return array<int, true> the lines that hold part of a token that runs
     */
    public static function lines(string $source): array
    {
        $lines = [];

        foreach (self::tokenize($source) as $token) {
            $last = $token->line + substr_count(rtrim($token->text, "\r\n"), "\n");

            for ($line = $token->line; $line <= $last; $line++) {
                $lines[$line] = true;
            }
        }

        return $lines;
    }

    /**
     * @return list<PhpToken> the tokens that run; source that does not parse is still split
     */
    private static function tokenize(string $source): array
    {
        return array_values(array_filter(
            PhpToken::tokenize($source),
            static fn(PhpToken $token): bool => ! in_array($token->id, self::IGNORED, true),
        ));
    }
}
