<?php

declare(strict_types=1);

namespace Nexus\Coverage;

/**
 * Pest's names for what it runs: the test file `tests/Feature/PostTest.php` becomes the class
 * `P\Tests\Feature\PostTest`, and `it('shows a post')` its method `__pest_evaluable_it_shows_a_post`.
 *
 * @see https://github.com/pestphp/pest/blob/5.x/src/Factories/TestCaseFactory.php
 * @see https://github.com/pestphp/pest/blob/5.x/src/Support/Str.php
 */
final readonly class Pest
{
    private const string CLASS_PREFIX = 'P\\';

    private const string METHOD_PREFIX = '__pest_evaluable_';

    /**
     * Whether Pest named the class after a test file without a namespace of its own.
     */
    public static function isTestClass(string $class): bool
    {
        return str_starts_with($class, self::CLASS_PREFIX);
    }

    /**
     * Whether the method is one Pest declares for a `test()` or an `it()`, not one a PHPUnit
     * test class declares.
     */
    public static function isTestMethod(string $method): bool
    {
        return str_starts_with($method, self::METHOD_PREFIX);
    }

    /**
     * @return string the class as Pest prints it, and as its `--filter` matches it: without the
     *                first `P\` in its name, wherever it is, as Pest removes it
     */
    public static function printedClass(string $class): string
    {
        return (string) preg_replace('/P\\\\/', '', $class, 1);
    }

    /**
     * @param string $path the test file, relative to the project
     *
     * @return string the class Pest declares for the tests of the file
     */
    public static function className(string $path): string
    {
        $basename = strstr(basename($path, '.php'), '.', true);
        $basename = $basename === false ? basename($path, '.php') : $basename;
        $class = str_replace('/', '\\', dirname(ucfirst($path)) . '/' . $basename);
        $class = (string) preg_replace('|%[a-fA-F0-9][a-fA-F0-9]|', '', $class);

        return self::CLASS_PREFIX . preg_replace('/[^\p{L}\p{N}\\\\]/u', '', $class);
    }

    /**
     * @param list<string> $describing the descriptions of the `describe()` blocks around the test,
     *                                 outermost first
     * @param string $description as `test()` takes it, or `it()` with `it ` before it
     *
     * @return string the description Pest shows, such as "`Post` → it shows a post"
     */
    public static function describe(array $describing, string $description): string
    {
        return implode('', array_map(static fn(string $block): string => "`{$block}` → ", $describing)) . $description;
    }

    /**
     * @param string $description the description Pest shows
     *
     * @return string the method Pest declares for the test
     */
    public static function methodName(string $description): string
    {
        $method = self::METHOD_PREFIX . str_replace(' ', '_', str_replace('_', '__', $description));

        return (string) preg_replace('/[^a-zA-Z0-9_\x80-\xff]/', '_', $method);
    }

    /**
     * @return string the test's description as far as the method name keeps it, for a test whose
     *                file cannot be read: Pest turns every character other than a letter, a
     *                digit or `_` into `_`
     */
    public static function description(string $method): string
    {
        if (! self::isTestMethod($method)) {
            return $method;
        }

        $words = explode('__', substr($method, strlen(self::METHOD_PREFIX)));

        return implode('_', array_map(static fn(string $part): string => str_replace('_', ' ', $part), $words));
    }
}
