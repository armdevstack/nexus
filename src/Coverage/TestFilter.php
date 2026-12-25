<?php

declare(strict_types=1);

namespace Nexus\Coverage;

/**
 * The `--filter` of PHPUnit and Pest that runs given tests, every data set of each, and every
 * test of given classes. Both take a regular expression as it is and match it against the name
 * they give a test: the class and the method, or for Pest the class it prints and the
 * description of the test, then ` with data set ...` for a test of a data set.
 */
final readonly class TestFilter
{
    /**
     * What follows the method in the name a runner gives a test: the data set, if any.
     */
    private const string DATA_SET = '(?: with data set .*)?$';

    /**
     * @param list<TestFilterName> $names the tests to run, and the classes to run whole: those
     *                                    named with no method
     *
     * @return string|null the regular expression that matches them and nothing else, its
     *                     classes sorted; null for no name, and for one too long for PHP to
     *                     compile, which a runner would take to match no test at all
     */
    public static function matching(array $names): ?string
    {
        $whole = [];
        $methods = [];

        foreach ($names as $name) {
            if ($name->method === null) {
                $whole[$name->class] = true;
            } else {
                $methods[$name->class][] = $name->method;
            }
        }

        $classes = array_values(array_unique([...array_keys($whole), ...array_keys($methods)]));
        sort($classes, SORT_STRING);
        $alternatives = array_map(static fn(string $class): string => self::quoted($class) . '::' . (isset($whole[$class]) ? '.*' : self::anyOf($methods[$class] ?? [])), $classes);
        $filter = '/^(?:' . implode('|', $alternatives) . ')' . self::DATA_SET . '/';

        return $classes !== [] && self::compiles($filter) ? $filter : null;
    }

    /**
     * The text as a regular expression matches it, the delimiter escaped.
     */
    private static function quoted(string $text): string
    {
        return preg_quote($text, '/');
    }

    /**
     * @param list<string> $methods
     *
     * @return string a group that matches any of the methods, sorted
     */
    private static function anyOf(array $methods): string
    {
        $methods = array_values(array_unique($methods));
        sort($methods, SORT_STRING);

        return '(?:' . implode('|', array_map(self::quoted(...), $methods)) . ')';
    }

    /**
     * Whether PHP compiles the regular expression, asked without the warning PHP gives for one
     * it cannot, as PHPUnit asks it.
     */
    private static function compiles(string $pattern): bool
    {
        set_error_handler(static fn(): bool => true);

        try {
            return preg_match($pattern, '') !== false;
        } finally {
            restore_error_handler();
        }
    }
}
