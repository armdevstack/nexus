<?php

declare(strict_types=1);

namespace Nexus\Project;

use Nexus\NexusException;

/**
 * The project's tests cannot be run with coverage: it has no test runner installed, or its PHP
 * has no coverage driver.
 */
final class TestRunFailed extends NexusException
{
    /**
     * Neither Pest nor PHPUnit is in the project's vendor/bin, most likely because its
     * dependencies are not installed.
     */
    public static function noRunner(string $root): self
    {
        return new self("{$root} has neither vendor/bin/pest nor vendor/bin/phpunit. Run composer install in the project first.");
    }

    /**
     * The PHP that runs the project loads neither PCOV nor Xdebug, so its tests cannot record
     * what they run.
     */
    public static function noCoverageDriver(string $phpBinary): self
    {
        return new self("{$phpBinary} has no coverage driver. Install PCOV (pecl install pcov) or Xdebug for it, or choose another PHP with --php.");
    }

    /**
     * Asking the PHP binary which extensions it loads failed.
     *
     * @param string $output what it printed, which says why
     */
    public static function driverUnknown(string $phpBinary, string $output): self
    {
        return new self("{$phpBinary} could not say which coverage driver it loads: {$output}");
    }
}
