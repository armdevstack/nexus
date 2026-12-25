<?php

declare(strict_types=1);

namespace Nexus\Coverage;

use Nexus\NexusException;

/**
 * A coverage report Nexus cannot read. The report as a whole stops `impact`; one file report
 * that cannot be read becomes a warning, and its file counts as not covered.
 */
final class UnreadableCoverage extends NexusException
{
    /**
     * The directory given as the report holds no readable index.xml: it is not an XML coverage
     * report, or the report was not written yet.
     */
    public static function missingIndex(string $directory): self
    {
        return new self("{$directory} holds no index.xml. Write the report with phpunit --coverage-xml=<directory> or pest --coverage-xml=<directory>.");
    }

    /**
     * A file of the report cannot be read as PHPUnit XML coverage.
     *
     * @param string $problem what is wrong, such as the error libxml gave
     */
    public static function malformed(string $file, string $problem): self
    {
        return new self("{$file} is not a PHPUnit XML coverage report: {$problem}");
    }

    /**
     * The index names a file report that is missing, unreadable, or outside the report
     * directory, which Nexus does not read.
     *
     * @param string $path the covered file, relative to the project
     * @param string $href its report, relative to the report directory
     */
    public static function missingFile(string $path, string $href): self
    {
        return new self("The coverage report of {$path} ({$href}) is missing, unreadable or outside the report directory.");
    }

    /**
     * The project holds none of the files the report covers, under any of the last
     * directories of its source: most likely the report is of another project.
     *
     * @param string $source the source directory where the tests ran
     */
    public static function noProjectFiles(string $source): self
    {
        return new self("None of the files the coverage report names, under {$source}, is in this project.");
    }
}
