<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\Ast;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassMethod;

/**
 * Reads the strings a component's `render()` returns, which Laravel takes as the name of a
 * view or as Blade (`Component::extractBladeViewFromString()`), and Livewire as Blade.
 */
final readonly class ComponentTemplates
{
    private const string RENDER = 'render';

    /**
     * Whether code may hold the template of a component, which code that never names
     * `render` does not, so it need not be read.
     *
     * @param string $code PHP source
     */
    public function mayHold(string $code): bool
    {
        return stripos($code, self::RENDER) !== false;
    }

    /**
     * @return list<ComponentTemplate> the strings the method itself returns, written whole;
     *                                 none for a method other than `render()`
     */
    public function of(ClassMethod $method): array
    {
        if ($method->name->toLowerString() !== self::RENDER) {
            return [];
        }

        $templates = [];

        foreach (Ast::ownReturns($method) as $return) {
            if ($return->expr instanceof String_) {
                $templates[] = new ComponentTemplate($return->expr->value, $this->firstLine($return->expr));
            }
        }

        return $templates;
    }

    /**
     * The line the text of the string starts on: a heredoc's after the line that opens it.
     */
    private function firstLine(String_ $string): int
    {
        $isDocument = in_array($string->getAttribute('kind'), [String_::KIND_HEREDOC, String_::KIND_NOWDOC], true);

        return $string->getStartLine() + ($isDocument ? 1 : 0);
    }
}
