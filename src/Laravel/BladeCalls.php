<?php

declare(strict_types=1);

namespace Nexus\Laravel;

/**
 * Reads the methods the PHP of a Blade view calls, wherever Blade runs PHP: its echoes and
 * `@php` blocks, the arguments of its directives, and the attributes a tag binds to PHP
 * (`:href="$post->url()"`). A call on an object is known by the name of the method alone; a
 * static call by the class it names in full. A call on an object Laravel gives every view,
 * such as `$errors` and `$loop`, or on one of its own objects a helper returns, such as
 * `auth()`, `now()` and `app()` with no arguments, runs none of the project's code and is left
 * out, and so is a call on the component a view belongs to, whose code the components are
 * followed for.
 */
final readonly class BladeCalls
{
    /**
     * The variables Laravel gives a view that hold its own objects, or the component the view
     * belongs to: the application, the errors, the loop of a `@foreach`, the attributes, the
     * slot and the object of a component, the view factory and data, and `$this`, the
     * component of a Livewire view and Laravel's engine in any other.
     */
    private const array FRAMEWORK_VARIABLES = ['$app', '$errors', '$loop', '$attributes', '$slot', '$component', '$__env', '$__data', '$this'];

    /**
     * Laravel's helpers that return one of its own objects whatever their arguments, lowercase.
     */
    private const array FRAMEWORK_HELPERS = ['auth', 'back', 'collect', 'logger', 'now', 'redirect', 'response', 'str', 'today', 'url', 'view'];

    /**
     * Laravel's helpers that return one of its own objects called with no arguments, lowercase:
     * with one, they return what the container, the cache, the config, the request or the
     * session holds under it, which may be an object of the project.
     */
    private const array BARE_FRAMEWORK_HELPERS = ['app', 'cache', 'config', 'cookie', 'request', 'session'];

    /**
     * An attribute a tag binds to PHP, `:href="..."`, as a component tag takes it; one written
     * `::href`, which Blade passes on as it is, is left out.
     */
    private const string BINDING = '/(?<=\s):\w[\w\-.:]*\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/';

    /**
     * The operators of a call on an object.
     */
    private const array OBJECT_OPERATORS = [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR];

    /**
     * The tokens before a name that make it no start of an expression: a member, the class of
     * a new object, or a function or closure being declared.
     */
    private const array MEMBER_OF = [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_NEW, T_FUNCTION, T_FN];

    /**
     * The tokens a piece of PHP has that say nothing of its calls.
     */
    private const array INSIGNIFICANT = [T_OPEN_TAG, T_WHITESPACE, T_COMMENT, T_DOC_COMMENT];

    /**
     * @param BladeSource $source tells the `@php` blocks and echoes of a view from its markup
     * @param BladeDirectives $directives finds the directives of the view
     */
    public function __construct(
        private BladeSource $source,
        private BladeDirectives $directives,
    ) {}

    /**
     * @param string $code the Blade source of a view
     *
     * @return list<BladeCall> each method the view calls, once, in the order of the pieces of
     *                         PHP that first call it
     */
    public function in(string $code): array
    {
        $calls = [];

        foreach ($this->pieces($code) as $php) {
            foreach ($this->callsIn($php) as $call) {
                $calls[$call->key()] ??= $call;
            }
        }

        return array_values($calls);
    }

    /**
     * @return list<string> the PHP of the view: its `@php` blocks and echoes, the arguments of
     *                      its directives, then the attributes its tags bind
     */
    private function pieces(string $code): array
    {
        $markup = $this->source->markup($code);
        preg_match_all(self::BINDING, $markup, $bindings, PREG_SET_ORDER);

        return [
            ...array_map(static fn(BladeCode $php): string => $php->code, $this->source->php($code)),
            ...array_map(static fn(BladeDirective $directive): string => $directive->arguments ?? '', $this->directives->all($markup)),
            ...array_map(static fn(array $binding): string => ($binding[1] ?? '') . ($binding[2] ?? ''), $bindings),
        ];
    }

    /**
     * @return list<BladeCall> the calls of the piece of PHP, in order
     */
    private function callsIn(string $php): array
    {
        $tokens = array_values(array_filter(token_get_all("<?php {$php}"), static fn(array|string $token): bool => ! is_array($token) || ! in_array($token[0], self::INSIGNIFICANT, true)));
        $calls = [];

        foreach (array_keys($tokens) as $at) {
            $call = self::callAt($tokens, $at);

            if ($call !== null) {
                $calls[] = $call;
            }
        }

        return $calls;
    }

    /**
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens the significant tokens of a
     *                                                              piece of PHP
     *
     * @return BladeCall|null the call whose operator, `->`, `?->` or `::`, is at the position;
     *                        null for none, and for a call left out
     */
    private static function callAt(array $tokens, int $at): ?BladeCall
    {
        $operator = $tokens[$at];
        $method = $tokens[$at + 1] ?? null;

        if (! is_array($operator) || ! is_array($method) || $method[0] !== T_STRING || ($tokens[$at + 2] ?? null) !== '(') {
            return null;
        }

        return match (true) {
            in_array($operator[0], self::OBJECT_OPERATORS, true) => self::onFramework($tokens, $at) ? null : new BladeCall(null, $method[1]),
            $operator[0] === T_DOUBLE_COLON => self::staticCall($tokens[$at - 1] ?? null, $method[1]),
            default => null,
        };
    }

    /**
     * @param array{0: int, 1: string, 2: int}|string|null $class the token before the `::`
     *
     * @return BladeCall|null the call of a class named in full; null for a class named by an
     *                        alias, `self`, `static` or `parent`, or by an expression
     */
    private static function staticCall(array|string|null $class, string $method): ?BladeCall
    {
        return is_array($class) && in_array($class[0], [T_NAME_FULLY_QUALIFIED, T_NAME_QUALIFIED], true) ? new BladeCall(ltrim($class[1], '\\'), $method) : null;
    }

    /**
     * Whether the object the operator at the position is called on is one Laravel gives every
     * view, or one of its own objects a helper returns.
     *
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     */
    private static function onFramework(array $tokens, int $operator): bool
    {
        $object = $tokens[$operator - 1] ?? null;

        if (is_array($object) && $object[0] === T_VARIABLE) {
            return in_array($object[1], self::FRAMEWORK_VARIABLES, true) && self::startsExpression($tokens, $operator - 1);
        }

        $open = $object === ')' ? self::opening($tokens, $operator - 1) : null;
        $helper = $open === null ? null : self::functionAt($tokens, $open - 1);

        return in_array($helper, self::FRAMEWORK_HELPERS, true)
            || (in_array($helper, self::BARE_FRAMEWORK_HELPERS, true) && $open === $operator - 2);
    }

    /**
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     *
     * @return string|null the function the call that starts at the position names, lowercase;
     *                     null when no call of a function starts there
     */
    private static function functionAt(array $tokens, int $at): ?string
    {
        $function = $tokens[$at] ?? null;

        return is_array($function) && in_array($function[0], [T_STRING, T_NAME_FULLY_QUALIFIED], true) && self::startsExpression($tokens, $at)
            ? strtolower(ltrim($function[1], '\\'))
            : null;
    }

    /**
     * Whether the token at the position starts an expression, rather than being a member, the
     * class of a new object, a function being declared, or the name of a variable variable.
     *
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     */
    private static function startsExpression(array $tokens, int $at): bool
    {
        $before = $tokens[$at - 1] ?? null;

        return $before !== '$' && ! (is_array($before) && in_array($before[0], self::MEMBER_OF, true));
    }

    /**
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     *
     * @return int|null the position of the `(` the `)` at the position closes; null for none
     */
    private static function opening(array $tokens, int $close): ?int
    {
        $depth = 0;

        for ($at = $close; $at >= 0; $at--) {
            $depth += match ($tokens[$at]) {
                ')' => 1,
                '(' => -1,
                default => 0,
            };

            if ($depth === 0) {
                return $at;
            }
        }

        return null;
    }
}
