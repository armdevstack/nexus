<?php

declare(strict_types=1);

namespace Nexus\Coverage;

use Nexus\Php\PhpFileParser;
use Nexus\Php\UnparsableFile;
use Nexus\Project\Project;
use PhpParser\Node\Stmt\Class_;
use PhpParser\NodeFinder;

/**
 * The classes a test file declares, as the `--filter` of its test runner knows them, for a
 * file the coverage report lists no test of: those a PHPUnit file declares, by their names,
 * or for a file of Pest's `test()` and `it()` calls, which declares none, the one Pest
 * declares for it.
 */
final readonly class TestFileClasses
{
    /**
     * @param PhpFileParser $parser reads the test file without running it
     */
    public function __construct(
        private PhpFileParser $parser,
    ) {}

    /**
     * @param string $path the test file, relative to the project
     *
     * @return list<TestFilterName>|null each class of the file, with no method, as every test
     *                                   of it is to run; null when the file cannot be read
     */
    public function in(Project $project, string $path): ?array
    {
        $file = $project->path($path);

        if (! is_file($file) || ! $project->contains($file)) {
            return null;
        }

        try {
            $statements = $this->parser->parse($file);
        } catch (UnparsableFile) {
            return null;
        }

        $declared = array_map(static fn(Class_ $class): ?string => $class->namespacedName?->toString(), new NodeFinder()->findInstanceOf($statements, Class_::class));
        $classes = array_values(array_filter($declared, static fn(?string $class): bool => $class !== null));

        return array_map(
            static fn(string $class): TestFilterName => new TestFilterName($class, null),
            $classes === [] ? [Pest::printedClass(Pest::className($path))] : $classes,
        );
    }
}
