<?php

declare(strict_types=1);

namespace Nexus\Php;

use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\InterpolatedStringPart;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\InterpolatedString;
use PhpParser\Node\Scalar\String_;

/**
 * The text a string starts with, as far as the source writes it: a name built at runtime,
 * such as `"services.{$name}"`, `'services.' . $name` or `sprintf('services.%s', $name)`,
 * starts with `services.`.
 */
final readonly class StringStart
{
    /**
     * @return string all of a written string; for a string built at runtime, the text it
     *                starts with, empty when it starts with no written text
     */
    public function of(Expr $expression): string
    {
        return match (true) {
            $expression instanceof String_ => $expression->value,
            $expression instanceof InterpolatedString => ($expression->parts[0] ?? null) instanceof InterpolatedStringPart ? $expression->parts[0]->value : '',
            $expression instanceof Concat => $this->of($expression->left),
            $this->isFormat($expression) => $this->formatStart(Ast::argument($expression, 0, 'format')),
            default => '',
        };
    }

    /**
     * @phpstan-assert-if-true FuncCall $expression
     */
    private function isFormat(Expr $expression): bool
    {
        return $expression instanceof FuncCall
            && $expression->name instanceof Name
            && in_array($expression->name->toLowerString(), ['sprintf', 'vsprintf'], true);
    }

    /**
     * @return string the format up to its first conversion, which `%%` does not start
     */
    private function formatStart(?Expr $format): string
    {
        $text = Ast::string($format) ?? '';
        $conversion = preg_match('/(?<!%)%(?!%)/', $text, $match, PREG_OFFSET_CAPTURE) === 1 ? $match[0][1] : strlen($text);

        return str_replace('%%', '%', substr($text, 0, $conversion));
    }
}
