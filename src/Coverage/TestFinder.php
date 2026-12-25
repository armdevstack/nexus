<?php

declare(strict_types=1);

namespace Nexus\Coverage;

use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Graph\SourceLocation;
use Nexus\Php\UnparsableFile;
use Nexus\Project\Project;
use Symfony\Component\Finder\Finder;

/**
 * Finds the file and the name a person reads of each test a coverage report names, and how
 * the `--filter` of its test runner knows it, from the project's source: Pest's descriptions
 * are read from the test files, never run.
 */
final readonly class TestFinder
{
    private const array EXCLUDED_DIRECTORIES = ['vendor', 'node_modules'];

    /**
     * @param PestNames $pest reads the descriptions of the tests in a Pest file
     */
    public function __construct(
        private PestNames $pest,
    ) {}

    /**
     * @param list<string> $ids the tests as the report names them, such as
     *                          `Tests\Unit\PostTest::test_title#draft`
     *
     * @return array<string, CoveredTest> by id, sorted
     */
    public function find(Project $project, array $ids, DiagnosticScope $diagnostics): array
    {
        $parts = array_map($this->parts(...), $ids);
        $pestClasses = array_any($parts, static fn(array $part): bool => Pest::isTestClass($part[0])) ? $this->pestClasses($project) : [];
        $files = array_map(fn(array $part): ?string => Pest::isTestClass($part[0]) ? $pestClasses[$part[0]] ?? null : $this->file($project, $part[0]), $parts);
        $pestFiles = array_filter($files, static fn(?string $file, int $index): bool => $file !== null && Pest::isTestMethod($parts[$index][1]), ARRAY_FILTER_USE_BOTH);
        $descriptions = $this->descriptions($project, array_values(array_unique($pestFiles)), $diagnostics);
        $tests = [];

        foreach ($ids as $index => $id) {
            [$class, $method, $variant] = $parts[$index];
            $description = Pest::isTestMethod($method) && $files[$index] !== null ? $descriptions[$files[$index]][$method] ?? null : null;
            $name = match (true) {
                Pest::isTestMethod($method) => $description ?? Pest::description($method),
                // A PHPT test is named by its file, on the machine where it ran.
                $method === '' => basename(str_replace('\\', '/', $class)),
                default => $method,
            };
            $tests[$id] = new CoveredTest($id, $name . $variant, $files[$index], self::filterName($class, $method, $description));
        }

        ksort($tests, SORT_STRING);

        return $tests;
    }

    /**
     * @param string|null $description the description of a test of Pest, as its file gives it
     *
     * @return TestFilterName|null how the `--filter` of the test runner knows the test: Pest
     *                             matches the class it prints and the description, which only
     *                             the file tells in full; null for a PHPT test, which no such
     *                             filter runs
     */
    private static function filterName(string $class, string $method, ?string $description): ?TestFilterName
    {
        return match (true) {
            Pest::isTestMethod($method) => new TestFilterName(Pest::printedClass($class), $description),
            $method === '' => null,
            default => new TestFilterName($class, $method),
        };
    }

    /**
     * @return array{string, string, string} the class, the method, and the data set,
     *                                       repetition or attempt that follows the method,
     *                                       such as `#draft`
     */
    private function parts(string $id): array
    {
        [$class, $method] = array_pad(explode('::', $id, 2), 2, '');
        preg_match('/^(?<method>.*?)(?<variant>(?:#| \((?:repetition|attempt) \d).*)?$/s', $method, $parts);

        return [$class, $parts['method'] ?? $method, $parts['variant'] ?? ''];
    }

    /**
     * @return string|null the file of a PHPUnit test class, by the project's PSR-4 namespaces,
     *                     autoload-dev first
     */
    private function file(Project $project, string $class): ?string
    {
        foreach ([...$project->devAutoload, ...$project->autoload] as $prefix => $directories) {
            if (! str_starts_with($class, $prefix)) {
                continue;
            }

            $relative = str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            $files = array_map(static fn(string $directory): string => ltrim("{$directory}/{$relative}", '/'), $directories);
            $found = array_find($files, static fn(string $file): bool => is_file($project->path($file)) && $project->contains($project->path($file)));

            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    /**
     * @return array<string, string> the class Pest declares for each PHP file in the test
     *                               directories => the file, relative to the project
     */
    private function pestClasses(Project $project): array
    {
        $directories = array_filter(
            $project->testDirectories(),
            static fn(string $directory): bool => is_dir($project->path($directory)) && $project->contains($project->path($directory)),
        );

        if ($directories === []) {
            return [];
        }

        $classes = [];
        $finder = Finder::create()->files()->name('*.php')->in(array_map($project->path(...), $directories))->exclude(self::EXCLUDED_DIRECTORIES)->sortByName();

        foreach ($finder as $file) {
            if ($project->contains($file->getPathname())) {
                $relative = $project->relativePath($file->getPathname());
                $classes[Pest::className($relative)] ??= $relative;
            }
        }

        return $classes;
    }

    /**
     * @param list<string> $files Pest test files, relative to the project
     *
     * @return array<string, array<string, string>> file => method => description
     */
    private function descriptions(Project $project, array $files, DiagnosticScope $diagnostics): array
    {
        $descriptions = [];

        foreach ($files as $file) {
            try {
                $descriptions[$file] = $this->pest->inFile($project->path($file));
            } catch (UnparsableFile $exception) {
                $diagnostics->notice(rtrim($exception->getMessage(), '.') . '; the names of its tests come from the coverage report.', new SourceLocation($file, $exception->sourceLine));
            }
        }

        return $descriptions;
    }
}
