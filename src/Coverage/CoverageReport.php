<?php

declare(strict_types=1);

namespace Nexus\Coverage;

use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Project\Project;

/**
 * Reads a coverage report that `phpunit --coverage-xml` or `pest --coverage-xml` wrote, on this
 * machine or another, into which tests ran which code of the project. No code runs.
 */
final readonly class CoverageReport
{
    /**
     * @param CoverageXml $xml reads the index and the file reports of the report
     * @param TestFinder $finder finds the file and the readable name of each test the report
     *                           names
     */
    public function __construct(
        private CoverageXml $xml,
        private TestFinder $finder,
    ) {}

    /**
     * @param string $directory the directory of the report, which holds index.xml
     *
     * @throws UnreadableCoverage when the report as a whole cannot be read
     */
    public function read(Project $project, string $directory, DiagnosticScope $diagnostics): TestCoverage
    {
        $index = $this->xml->index($directory);
        $root = ReportRoot::find($project, $index->source, $index->files) ?? throw UnreadableCoverage::noProjectFiles($index->source);
        $ids = new TestIds();
        $ids->share($index->tests);
        $methods = [];
        $files = [];
        $unreadable = [];

        foreach ($index->files as $file) {
            try {
                $report = $this->fileReport($directory, $file->href, $root->projectPath($file));
            } catch (UnreadableCoverage $exception) {
                $unreadable[] = $exception->getMessage();

                continue;
            }

            $methods += array_map($ids->share(...), $report->testsByMethod());
            $files[$root->projectPath($file)] = $ids->share($report->tests());
        }

        $this->noteUnreadable($unreadable, $diagnostics);
        $this->noteMissingFiles($project, array_keys($files), $diagnostics);
        ksort($methods, SORT_STRING);
        ksort($files, SORT_STRING);

        return new TestCoverage($this->finder->find($project, $ids->all(), $diagnostics), $methods, $files);
    }

    /**
     * A report copied without its file reports would otherwise give one warning per file.
     *
     * @param list<string> $problems
     */
    private function noteUnreadable(array $problems, DiagnosticScope $diagnostics): void
    {
        if (count($problems) === 1) {
            $diagnostics->warning($problems[0]);
        } elseif ($problems !== []) {
            $diagnostics->warning(count($problems) . " file reports of the coverage report cannot be read, so their files count as not covered. The first: {$problems[0]}");
        }
    }

    /**
     * @param list<string> $paths the files the report covers, relative to the project
     */
    private function noteMissingFiles(Project $project, array $paths, DiagnosticScope $diagnostics): void
    {
        $missing = count(array_filter($paths, static fn(string $path): bool => ! is_file($project->path($path))));

        if ($missing > 0) {
            $diagnostics->notice("{$missing} of the files the coverage report covers are not in the project: the report is older than the code, or from another project.");
        }
    }

    /**
     * @param string $href the file report, relative to the report directory
     * @param string $path the file it reports on, relative to the project
     *
     * @throws UnreadableCoverage
     */
    private function fileReport(string $directory, string $href, string $path): FileReport
    {
        $report = realpath("{$directory}/{$href}");
        $inside = realpath($directory) . DIRECTORY_SEPARATOR;

        if ($report === false || ! str_starts_with($report, $inside) || ! is_file($report) || ! is_readable($report)) {
            throw UnreadableCoverage::missingFile($path, $href);
        }

        return $this->xml->file($report);
    }
}
