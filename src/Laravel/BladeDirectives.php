<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Closure;

/**
 * Finds the directives of a Blade view that take arguments, as
 * `BladeCompiler::compileStatements()` finds them: an `@` not escaped as `@@` nor part of a
 * word, a name, and the arguments in parentheses up to the first `)` at which the PHP tokens
 * of the arguments end on that `)` and balance, so a parenthesis in a string or a comment
 * does not count.
 */
final readonly class BladeDirectives
{
    /**
     * A directive before its arguments.
     */
    private const string DIRECTIVE = '/(?<![\w@])@(\w+)[ \t]*(?=\()/';

    /**
     * How far Nexus looks for the end of the arguments, in bytes, so arguments that never
     * balance cost no more than this.
     */
    private const int LONGEST_ARGUMENTS = 65536;

    /**
     * @param string $markup the source Blade compiles directives from, as
     *                       `BladeSource::markup()` gives it
     * @param list<string> $names the directives to find, lowercase
     *
     * @return list<BladeDirective> in the order they come
     */
    public function in(string $markup, array $names): array
    {
        return $this->found($markup, static fn(string $name): bool => in_array($name, $names, true));
    }

    /**
     * @param string $markup the source Blade compiles directives from, as
     *                       `BladeSource::markup()` gives it
     *
     * @return list<BladeDirective> every directive that takes arguments, whatever its name, in
     *                              the order they come
     */
    public function all(string $markup): array
    {
        return $this->found($markup, static fn(string $name): bool => true);
    }

    /**
     * @param Closure(string): bool $wanted whether a directive of the lowercase name is found
     *
     * @return list<BladeDirective>
     */
    private function found(string $markup, Closure $wanted): array
    {
        preg_match_all(self::DIRECTIVE, $markup, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $directives = [];

        foreach ($matches as $match) {
            $name = strtolower($match[1][0]);
            $open = $match[0][1] + strlen($match[0][0]);

            if ($wanted($name)) {
                $directives[] = new BladeDirective($name, $this->arguments($markup, $open), substr_count($markup, "\n", 0, $open) + 1);
            }
        }

        return $directives;
    }

    /**
     * @param int $open the offset of the opening parenthesis
     *
     * @return string|null the arguments with their parentheses; null for arguments that do not
     *                     balance within the length Nexus looks through
     */
    private function arguments(string $markup, int $open): ?string
    {
        $last = min(strlen($markup), $open + self::LONGEST_ARGUMENTS) - 1;

        for ($close = strpos($markup, ')', $open); $close !== false && $close <= $last; $close = strpos($markup, ')', $close + 1)) {
            $arguments = substr($markup, $open, $close - $open + 1);

            if ($this->isBalanced($arguments)) {
                return $arguments;
            }
        }

        return null;
    }

    /**
     * Whether the PHP tokens of the arguments end on their closing parenthesis and hold as
     * many of each, as `BladeCompiler::hasEvenNumberOfParentheses()` tells it.
     */
    private function isBalanced(string $arguments): bool
    {
        $tokens = token_get_all("<?php {$arguments}");
        $parentheses = array_count_values(array_filter($tokens, static fn(array|string $token): bool => $token === '(' || $token === ')'));

        return end($tokens) === ')' && ($parentheses['('] ?? 0) === ($parentheses[')'] ?? 0);
    }
}
