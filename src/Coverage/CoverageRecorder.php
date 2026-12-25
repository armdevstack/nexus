<?php

declare(strict_types=1);

namespace Nexus\Coverage;

use Closure;
use Nexus\Project\CoverageDriver;
use Nexus\Project\Directories;
use Nexus\Project\DirectoryFailed;
use Nexus\Project\InvalidProject;
use Nexus\Project\Project;
use Nexus\Project\TestRunner;
use Nexus\Project\TestSuite;

/**
 * Writes a coverage report of the project into `.nexus/coverage`, where `impact` reads it, by
 * running its tests. The runner writes into a directory of its own, which takes the place of
 * the last report only once it holds a readable one, so a run that breaks off leaves the last
 * report as it was.
 */
final readonly class CoverageRecorder
{
    /**
     * The directory of the report inside `.nexus`.
     */
    public const string DIRECTORY = 'coverage';

    private const string PARTIAL_SUFFIX = '.partial';

    /**
     * @param TestSuite $suite runs the project's tests
     * @param CoverageXml $xml reads the index of the report the run wrote
     * @param Directories $directories prepares and replaces the report directory
     */
    public function __construct(
        private TestSuite $suite,
        private CoverageXml $xml,
        private Directories $directories,
    ) {}

    /**
     * The directory of the report `nexus coverage` wrote last, where `impact` looks when it is
     * given none; null when there is none, or when `.nexus` is a symbolic link, which Nexus
     * does not read through.
     */
    public function lastReport(Project $project): ?string
    {
        try {
            $directory = $project->nexusPath(self::DIRECTORY);
        } catch (InvalidProject) {
            return null;
        }

        return $this->xml->hasIndex($directory) ? $directory : null;
    }

    /**
     * Runs every test of the project with the runner and the driver given and keeps the report
     * the run writes, also when some tests fail.
     *
     * @param Closure(string): void $output receives what the runner prints, as it prints it
     *
     * @throws InvalidProject when `.nexus` is a symbolic link
     * @throws DirectoryFailed when the report directory cannot be prepared or put in place
     * @throws CoverageNotRecorded when the run wrote no report Nexus can read
     */
    public function record(Project $project, TestRunner $runner, CoverageDriver $driver, Closure $output): RecordedCoverage
    {
        $directory = $project->nexusPath(self::DIRECTORY);
        $partial = $directory . self::PARTIAL_SUFFIX;
        $this->directories->remove($partial);
        $this->directories->create(dirname($partial));
        $exitCode = $this->suite->run($project, $runner, $driver, $partial, $output);

        if (! $this->xml->hasIndex($partial)) {
            $this->directories->remove($partial);

            throw CoverageNotRecorded::noReport($runner, $exitCode);
        }

        try {
            $index = $this->xml->index($partial);
        } catch (UnreadableCoverage $unreadable) {
            $this->directories->remove($partial);

            throw CoverageNotRecorded::unreadable($runner, $unreadable->getMessage());
        }

        $this->directories->replace($directory, $partial);

        return new RecordedCoverage($directory, $exitCode, count($index->tests), count($index->files));
    }
}
