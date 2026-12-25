<?php

declare(strict_types=1);

namespace Nexus\Php;

use PhpParser\Comment\Doc;
use PHPStan\PhpDocParser\Lexer\Lexer;
use PHPStan\PhpDocParser\Parser\ConstExprParser;
use PHPStan\PhpDocParser\Parser\PhpDocParser;
use PHPStan\PhpDocParser\Parser\TokenIterator;
use PHPStan\PhpDocParser\Parser\TypeParser;
use PHPStan\PhpDocParser\ParserConfig;

/**
 * Parses doc comments with the parser PHPStan itself uses, so a type reads as PHPStan reads it.
 * Every node knows its line within the comment and the tokens it was read from.
 */
final readonly class DocCommentParser
{
    /**
     * Far longer than the doc comment of any real class, which runs to a few kilobytes.
     */
    private const int MAX_LENGTH = 65_536;

    /**
     * Far deeper than any real type, such as `array<string, list<array{id: int}>>`; the parser
     * descends once per level, and PHP frees a deep tree recursively.
     */
    private const int MAX_NESTING = 64;

    private Lexer $lexer;

    private PhpDocParser $parser;

    /**
     * Builds PHPStan's lexer and parser, set to record the line and the tokens of each node.
     */
    public function __construct()
    {
        $config = new ParserConfig(['lines' => true, 'indexes' => true]);
        $constants = new ConstExprParser($config);
        $this->lexer = new Lexer($config);
        $this->parser = new PhpDocParser($config, new TypeParser($config, $constants), $constants);
    }

    /**
     * The tags and text of the comment. A tag PHPDoc cannot read becomes an invalid tag value,
     * never an error.
     *
     * @throws UnreadableDocComment when the comment is too long or nests too deep to parse
     *                              safely
     */
    public function parse(Doc $comment): ParsedDocComment
    {
        $text = $comment->getText();

        if (strlen($text) > self::MAX_LENGTH) {
            throw UnreadableDocComment::tooLong(self::MAX_LENGTH);
        }

        if ($this->nesting($text) > self::MAX_NESTING) {
            throw UnreadableDocComment::nestedTooDeep(self::MAX_NESTING);
        }

        $tokens = $this->lexer->tokenize($text);

        return new ParsedDocComment($this->parser->parse(new TokenIterator($tokens)), $tokens);
    }

    /**
     * The deepest the brackets of the text nest, counted as if every bracket opened or closed
     * a type, the prose between included.
     */
    private function nesting(string $text): int
    {
        $depth = 0;
        $deepest = 0;

        foreach (str_split(preg_replace('/[^<>(){}\[\]]/', '', $text) ?? $text) as $character) {
            if (str_contains('<({[', $character)) {
                $deepest = max($deepest, ++$depth);
            } elseif (str_contains('>)}]', $character)) {
                $depth = max($depth - 1, 0);
            }
        }

        return $deepest;
    }
}
