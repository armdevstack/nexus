<?php

declare(strict_types=1);

namespace Nexus\Benchmark;

/**
 * Where a PHP file that Nexus cannot trace yet sits in the project.
 */
enum UntracedArea: string
{
    case Tests = 'tests';
    case Views = 'views';
    case Translations = 'translations';
    case RoutesAndConfig = 'routes and config';
    case Other = 'other';

    /**
     * @param list<string> $paths files Nexus could not trace, PHP or not
     *
     * @return array<string, int> how many of the PHP files sit in each area, by area
     */
    public static function count(array $paths): array
    {
        $areas = array_map(static fn(string $path): string => self::of($path)->value, array_filter($paths, static fn(string $path): bool => str_ends_with($path, '.php')));

        return array_count_values($areas);
    }

    /**
     * The area of a path relative to the project root, the first that matches: tests, Blade
     * views, translations, routes and config, else other code.
     */
    public static function of(string $path): self
    {
        return match (true) {
            str_starts_with($path, 'tests/') => self::Tests,
            str_ends_with($path, '.blade.php') => self::Views,
            str_starts_with($path, 'lang/'), str_starts_with($path, 'resources/lang/') => self::Translations,
            str_starts_with($path, 'routes/'), str_starts_with($path, 'config/') => self::RoutesAndConfig,
            default => self::Other,
        };
    }
}
