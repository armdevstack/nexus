<?php

declare(strict_types=1);

namespace Nexus\Php;

use PHPStan\PhpDocParser\Ast\Attribute;
use PHPStan\PhpDocParser\Ast\Node;
use PHPStan\PhpDocParser\Ast\PhpDoc\PhpDocNode;
use PHPStan\PhpDocParser\Lexer\Lexer;

/**
 * A doc comment as PHPStan's parser reads it: its tags, each knowing its line, and the tokens
 * they were read from, so a type can be shown as the comment writes it.
 */
final readonly class ParsedDocComment
{
    /**
     * @param list<array{string, int, int}> $tokens the tokens of the comment: value, type and
     *                                              line, as PHPStan's lexer gives them
     */
    public function __construct(
        public PhpDocNode $node,
        private array $tokens,
    ) {}

    /**
     * The text of a node of the comment as the comment writes it, such as `string|null`,
     * where PHPStan's own printer would give `(string | null)`. A node written over several
     * lines comes on one, without the ` * ` that starts each line and with each run of white
     * space made one space.
     */
    public function text(Node $node): string
    {
        $start = $node->getAttribute(Attribute::START_INDEX);
        $end = $node->getAttribute(Attribute::END_INDEX);

        if (! is_int($start) || ! is_int($end)) {
            return (string) $node;
        }

        $text = implode('', array_map(
            static fn(array $token): string => $token[Lexer::TYPE_OFFSET] === Lexer::TOKEN_PHPDOC_EOL ? ' ' : $token[Lexer::VALUE_OFFSET],
            array_slice($this->tokens, $start, $end - $start + 1),
        ));

        return trim(preg_replace('/\s+/', ' ', $text) ?? $text);
    }

    /**
     * The line of the comment the node starts on, the first being 1, or null when the parser
     * did not keep where the node is. Counted from the line feeds before the node: PHPStan's
     * lexer counts only the ends of lines, not the line feeds inside a quoted string of an
     * annotation such as `@Table(name="...")`.
     */
    public function line(Node $node): ?int
    {
        $start = $node->getAttribute(Attribute::START_INDEX);

        if (! is_int($start)) {
            return null;
        }

        return 1 + substr_count(implode('', array_column(array_slice($this->tokens, 0, $start), Lexer::VALUE_OFFSET)), "\n");
    }
}
