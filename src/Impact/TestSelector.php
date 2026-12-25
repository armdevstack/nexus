<?php

declare(strict_types=1);

namespace Nexus\Impact;

use Nexus\Analysis\AnalysisResult;
use Nexus\Coverage\TestCoverage;
use Nexus\Coverage\TestFileClasses;
use Nexus\Graph\Confidence;
use Nexus\Graph\Node;
use Nexus\Php\ClassIndex;
use Nexus\Php\ClassInfo;
use Nexus\Php\PhpFileParser;
use Nexus\Php\UnparsableFile;
use Nexus\Project\Project;
use PhpParser\Node\Stmt\Class_;
use PhpParser\NodeFinder;

/**
 * Picks the tests that ran the changed code, or an action, a job, a listener or a resource
 * the change reaches, from a coverage report of a run before the change.
 */
final readonly class TestSelector
{
    /**
     * Files at the root of the project that can change what any test does.
     */
    private const array SHARED_FILES = ['composer.json', 'composer.lock', 'phpunit.xml', 'phpunit.xml.dist', 'phpunit.dist.xml', '.env.testing'];

    /**
     * Directories whose files other than PHP the application reads, such as translations, views
     * and schema dumps: no coverage report covers them.
     */
    private const array READ_DIRECTORIES = ['app', 'bootstrap', 'config', 'database', 'lang', 'resources/lang', 'resources/views', 'routes'];

    /**
     * @param Propagator $propagator follows one changed class body on its own, to the actions
     *                               it reaches
     * @param PhpFileParser $parser reads a changed test file, to tell whether it declares an
     *                              abstract test class
     * @param TestFileClasses $testClasses reads the classes of a changed test file the
     *                                     coverage report lists no test of, to run each whole
     */
    public function __construct(
        private Propagator $propagator,
        private PhpFileParser $parser,
        private TestFileClasses $testClasses,
    ) {}

    /**
     * @param list<Affected> $affected what the changes reach in the graph
     * @param ProjectFacts $facts the calls, the casts, the config reads and the views of the
     *                            project, to follow one change on its own, a changed config
     *                            value and a changed view
     */
    public function select(AnalysisResult $analysis, ChangeSet $changes, array $affected, TestCoverage $coverage, ProjectFacts $facts): TestSelection
    {
        $selected = new SelectedTests();
        $project = $analysis->project;
        $codeFiles = array_map(static fn(CodeChange $change): string => $change->location->file, $changes->code);

        // Each test keeps its first reason among equals: its own file changing tells the most,
        // a file that runs with nearly every test, such as routes, the least.
        $testFiles = array_filter(
            array_unique([...$changes->unplaced, ...$codeFiles]),
            fn(string $path): bool => $this->testFileChange($path, $coverage, $project, $selected) || $this->sharedChange($path, $project, $selected),
        );
        $unrunBodies = [];

        foreach ($changes->code as $change) {
            if (in_array($change->location->file, $testFiles, true)) {
                continue;
            }

            // An interface has no line to run, so a report may leave its file out; the classes
            // that implement it are what the tests ran.
            if (! $coverage->covers($change->location->file) && $analysis->classes->declaration($change->class)?->isInterface !== true) {
                $selected->addNotCovered($change->location->file);
            } elseif ($change->scope === ChangeScope::Method) {
                $this->methodChange($change, $coverage, $analysis->classes, $selected);
            } elseif (! $this->bodyChange($change, $coverage, $analysis->classes, $selected)) {
                $unrunBodies[] = $change;
            }
        }

        foreach ($changes->nodes as $change) {
            $this->nodeChange($change, $analysis, $coverage, $selected);
        }

        foreach ($changes->config as $change) {
            $this->configChange($change, $analysis->classes, $facts->config, $coverage, $selected);
        }

        foreach ($changes->views as $change) {
            $this->viewChange($change, $analysis->classes, $facts->views, $coverage, $selected);
        }

        foreach (array_diff($changes->unplaced, $testFiles) as $path) {
            $this->otherChange($path, $coverage, $selected);
        }

        $this->reachedEntries($affected, $coverage, $analysis->classes, $selected);

        // A property or constant has no line a test runs: a test that ran an action, a job or
        // a listener the change reaches ran it.
        foreach ($unrunBodies as $change) {
            $reached = $this->propagator->propagate(new ChangeSet([$change]), $analysis->graph, $analysis->classes, $facts);

            if (! $this->runsAnyEntry($reached, $coverage, $analysis->classes)) {
                $selected->addUntested($change->class);
            }
        }

        return $selected->selection();
    }

    /**
     * @param list<Affected> $affected
     */
    private function reachedEntries(array $affected, TestCoverage $coverage, ClassIndex $classes, SelectedTests $selected): void
    {
        foreach ($affected as $item) {
            $code = $this->entryCode($item->node, $classes);

            if ($code !== null) {
                [$class, $method] = $code;
                $because = "ran {$class}::{$method}, which the change in {$this->subject($item->path[0])} reaches";
                $selected->add($coverage->testsRunningMethod($class, $method), Confidence::Inferred, $because);
            }
        }
    }

    /**
     * @param list<Affected> $affected
     */
    private function runsAnyEntry(array $affected, TestCoverage $coverage, ClassIndex $classes): bool
    {
        foreach ($affected as $item) {
            $code = $this->entryCode($item->node, $classes);

            if ($code !== null && $coverage->testsRunningMethod(...$code) !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{string, string}|null the class or trait that declares the method PHP runs
     *                                    for an action, a job, a listener or a resource, the
     *                                    one that handles it (the first its `methods` name,
     *                                    such as the `render()` of a Livewire page or the
     *                                    `toArray()` of a resource), and the method's name
     *                                    there, which an `as` may change; null for another
     *                                    kind of node
     */
    private function entryCode(Node $node, ClassIndex $classes): ?array
    {
        $class = $node->attributes['class'] ?? null;
        $methods = $node->attributes['methods'] ?? null;
        $method = is_array($methods) && is_string($methods[0] ?? null) ? $methods[0] : $node->attributes['method'] ?? null;

        if (! $node->kind->isEntry() || ! is_string($class) || ! is_string($method)) {
            return null;
        }

        $composed = $classes->composedMethod($class, $method);

        return $composed === null ? [$class, $method] : [$composed->part->name, $composed->name];
    }

    /**
     * @return string what a node id names, without its kind, such as the class of `code:App\Models\Post`
     */
    private function subject(string $id): string
    {
        return explode(':', $id, 2)[1] ?? $id;
    }

    private function methodChange(CodeChange $change, TestCoverage $coverage, ClassIndex $classes, SelectedTests $selected): void
    {
        $method = (string) $change->method;
        $name = "{$change->class}::{$method}";

        if ($coverage->knowsMethod($change->class, $method)) {
            $tests = $coverage->testsRunningMethod($change->class, $method);
            $selected->add($tests, Confidence::Observed, "ran {$name}");

            if ($tests === []) {
                $selected->addUntested($name);
            }

            return;
        }

        // A method the report does not know is newer than the report: the tests that ran its
        // class, or a class that inherits it, are the nearest to it.
        foreach ($this->family($change->class, $classes) as $class) {
            $because = match (true) {
                strcasecmp($class, $change->class) === 0 => "ran {$class}, which has the new method {$method}",
                $classes->declaration($change->class)?->isTrait === true => "ran {$class}, which uses the new method {$name}",
                default => "ran {$class}, which inherits the new method {$name}",
            };
            $selected->add($coverage->testsRunningClass($class), Confidence::Inferred, $because);
        }

        $selected->addUntested($name);
    }

    /**
     * A property, a constant, a case or the declaration changes what every method of the class
     * works with, and of the classes that take members from it.
     *
     * @return bool whether a test ran the class or one of those
     */
    private function bodyChange(CodeChange $change, TestCoverage $coverage, ClassIndex $classes, SelectedTests $selected): bool
    {
        $found = false;
        $declaration = $classes->declaration($change->class);

        foreach ($this->family($change->class, $classes) as $class) {
            $tests = $coverage->testsRunningClass($class);
            $found = $found || $tests !== [];
            $because = match (true) {
                strcasecmp($class, $change->class) === 0 => "ran {$class}, whose class body changed",
                $declaration?->isTrait === true => "ran {$class}, which uses {$change->class}",
                $declaration?->isInterface === true => "ran {$class}, which implements {$change->class}",
                default => "ran {$class}, which inherits from {$change->class}",
            };
            $selected->add($tests, Confidence::Inferred, $because);
        }

        return $found;
    }

    /**
     * @return list<string> the class and the classes and enums of the project that take members
     *                      from it: its subclasses, or the users of a trait, or the
     *                      implementations of an interface
     */
    private function family(string $class, ClassIndex $classes): array
    {
        return [$class, ...array_map(static fn(ClassInfo $info): string => $info->name, $classes->inheritors($class))];
    }

    /**
     * A changed migration selects the tests that ran its file. A changed route selects the
     * tests that ran its action, rather than those that ran the route file, which runs with
     * nearly every test.
     */
    private function nodeChange(NodeChange $change, AnalysisResult $analysis, TestCoverage $coverage, SelectedTests $selected): void
    {
        $node = $analysis->graph->node($change->node);
        $code = $node === null ? null : $this->entryCode($node, $analysis->classes);

        if ($code === null) {
            $this->fileChange($change->location->file, $coverage, $selected);

            return;
        }

        [$class, $method] = $code;
        $this->runMethod($class, $method, Confidence::Observed, "whose routes changed in {$change->location->file}", $analysis->classes, $coverage, $selected);
    }

    /**
     * A changed config value selects the tests that ran a method that reads it. A value no
     * method of the project reads, such as one a view reads, selects the tests that ran its
     * file, as any other changed PHP file does.
     */
    private function configChange(ConfigChange $change, ClassIndex $classes, ConfigReaders $readers, TestCoverage $coverage, SelectedTests $selected): void
    {
        $found = $readers->readersOf($change);

        if ($found === []) {
            $this->fileChange($change->location->file, $coverage, $selected);
        }

        foreach ($found as $reader) {
            $read = $reader->readOf($change);
            $because = match (true) {
                $read === null, $read->isPrefix => "which reads a config key built at runtime, {$change->key} perhaps",
                default => "which reads {$read->key}",
            };
            $confidence = $read?->holds($change->key) === true ? Confidence::Observed : Confidence::Inferred;
            $this->runMethod($reader->class, $reader->method, $confidence, $because, $classes, $coverage, $selected);
        }
    }

    /**
     * A changed view selects the tests that ran a method that renders it, itself or through the
     * views that render it. A view no method of the project renders is one no report covers.
     */
    private function viewChange(ViewChange $change, ClassIndex $classes, Views $views, TestCoverage $coverage, SelectedTests $selected): void
    {
        $found = $views->renderersOf($change);

        if ($found === []) {
            $this->fileChange($change->location->file, $coverage, $selected);
        }

        foreach ($found as [$renderer, $render, $chain]) {
            $rendered = $chain[count($chain) - 1];
            $because = match (true) {
                $render->isPrefix => "which renders a view whose name is built at runtime, {$rendered} perhaps",
                count($chain) === 1 => "which renders {$change->view}",
                default => "which renders {$rendered}, which renders {$change->view} in turn",
            };
            $confidence = count($chain) === 1 && $render->names($change->view) ? Confidence::Observed : Confidence::Inferred;
            $this->runMethod($renderer->class, $renderer->method, $confidence, $because, $classes, $coverage, $selected);
        }
    }

    /**
     * Selects the tests that ran a method whose behaviour a change alters, or says that no
     * test ran it, or that the report does not cover its file.
     *
     * @param string $class the class, trait or enum that declares the method
     * @param string $because why the method counts, after its name
     */
    private function runMethod(string $class, string $method, Confidence $confidence, string $because, ClassIndex $classes, TestCoverage $coverage, SelectedTests $selected): void
    {
        $name = "{$class}::{$method}";
        $file = $classes->declaration($class)?->location->file;

        if ($file !== null && ! $coverage->covers($file)) {
            $selected->addNotCovered($file);

            return;
        }

        $tests = $coverage->testsRunningMethod($class, $method);
        $selected->add($tests, $confidence, "ran {$name}, {$because}");

        if ($tests === []) {
            $selected->addUntested($name);
        }
    }

    private function fileChange(string $path, TestCoverage $coverage, SelectedTests $selected): void
    {
        if (! $coverage->covers($path)) {
            $selected->addNotCovered($path);

            return;
        }

        $tests = $coverage->testsRunningFile($path);
        $selected->add($tests, Confidence::Observed, "ran {$path}");

        if ($tests === []) {
            $selected->addUntested($path);
        }
    }

    /**
     * A changed PHP file outside the classes, such as routes or a helper, selects the tests that
     * ran it; another file the application reads is one no report covers.
     */
    private function otherChange(string $path, TestCoverage $coverage, SelectedTests $selected): void
    {
        if (str_ends_with($path, '.php')) {
            $this->fileChange($path, $coverage, $selected);
        } elseif (array_any(self::READ_DIRECTORIES, static fn(string $directory): bool => str_starts_with($path, "{$directory}/"))) {
            $selected->addNotCovered($path);
        }
    }

    /**
     * @return bool whether the file is a test file, which is then handled: its tests run, every
     *              test runs for an abstract test class, and a deleted one has none to run
     */
    private function testFileChange(string $path, TestCoverage $coverage, Project $project, SelectedTests $selected): bool
    {
        $tests = $coverage->testsInFile($path);

        if ($tests !== []) {
            $selected->add($tests, Confidence::Certain, "is in {$path}, which changed");

            return true;
        }

        if (! $this->isTestFile($path, $project)) {
            return false;
        }

        if ($this->declaresAbstractClass($project, $path)) {
            $selected->addShared($path);
        } elseif (is_file($project->path($path))) {
            $selected->addUnknownTestFile($path, $this->testClasses->in($project, $path));
        }

        return true;
    }

    /**
     * @return bool whether every test can depend on the file, which is then handled: the
     *              configuration of the tests and of their dependencies, and the files beside
     *              the tests, such as a base test case, Pest.php, a helper or a fixture
     */
    private function sharedChange(string $path, Project $project, SelectedTests $selected): bool
    {
        $shared = in_array($path, self::SHARED_FILES, true)
            || array_any($project->testDirectories(), static fn(string $directory): bool => str_starts_with($path, "{$directory}/"));

        if ($shared) {
            $selected->addShared($path);
        }

        return $shared;
    }

    /**
     * Whether the file is a test by the PHPUnit convention: a `Test.php` file in a test
     * directory of the project.
     */
    private function isTestFile(string $path, Project $project): bool
    {
        return str_ends_with($path, 'Test.php')
            && array_any($project->testDirectories(), static fn(string $directory): bool => str_starts_with($path, "{$directory}/"));
    }

    /**
     * An abstract test class runs through the classes that extend it, which its file does not
     * name.
     */
    private function declaresAbstractClass(Project $project, string $path): bool
    {
        $file = $project->path($path);

        if (! is_file($file) || ! $project->contains($file)) {
            return false;
        }

        try {
            $statements = $this->parser->parse($file);
        } catch (UnparsableFile) {
            return false;
        }

        return array_any(new NodeFinder()->findInstanceOf($statements, Class_::class), static fn(Class_ $class): bool => $class->isAbstract());
    }
}
