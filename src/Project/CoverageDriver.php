<?php

declare(strict_types=1);

namespace Nexus\Project;

/**
 * A PHP extension that records which lines the tests run, for the runner's coverage report.
 * PHPUnit uses PCOV when both are loaded, and so does Nexus.
 */
enum CoverageDriver: string
{
    case Pcov = 'pcov';
    case Xdebug = 'xdebug';

    /**
     * The extension's name as its users write it.
     */
    public function label(): string
    {
        return match ($this) {
            self::Pcov => 'PCOV',
            self::Xdebug => 'Xdebug',
        };
    }

    /**
     * The settings that make the driver record the whole project but its vendor directory.
     * Left alone, PCOV records only the first of src/, lib/ and app/ it finds, so lines in
     * routes/ or database/ would count as never run even when phpunit.xml lists them.
     *
     * @return list<string> arguments for the PHP binary, before the script
     */
    public function phpArguments(Project $project): array
    {
        return match ($this) {
            self::Pcov => [
                '-d', 'pcov.enabled=1',
                '-d', "pcov.directory={$project->root}",
                '-d', 'pcov.exclude=~^' . preg_quote("{$project->root}/vendor/", '~') . '~',
            ],
            self::Xdebug => [],
        };
    }

    /**
     * @return array<string, string> environment variables for the PHP binary: Xdebug records
     *                               coverage only in its coverage mode
     */
    public function environment(): array
    {
        return match ($this) {
            self::Pcov => [],
            self::Xdebug => ['XDEBUG_MODE' => 'coverage'],
        };
    }
}
