<?php

declare(strict_types=1);

namespace Nexus\Impact;

use Nexus\Graph\Graph;
use Nexus\Graph\NodeId;
use Nexus\Graph\NodeKind;
use Nexus\Graph\SourceLocation;
use Nexus\Impact\Diff\FileChange;
use Nexus\Impact\Diff\FileStatus;
use Nexus\Laravel\Registrations;
use Nexus\Php\ClassIndex;
use Nexus\Php\ClassInfo;
use Nexus\Php\CodeTokens;
use Nexus\Php\FileShape;
use Nexus\Php\ShapeReader;
use Nexus\Project\Project;

/**
 * Places the changes of a diff in the code and the graph of the project.
 *
 * A PHP file is compared with its version before the change, rebuilt from the diff, by what
 * its code does. Changes to comments, layout and unused imports are left out, a class,
 * trait, interface or enum counts as changed only where its methods or its body behave
 * differently, a route file only where the routes it registers do, a config file only where
 * its values do, and a view unless only its Blade comments changed; changed lines serve only
 * to show where.
 */
final readonly class ChangeLocator
{
    /**
     * @param ShapeReader $shapes reads what the code of each version of a PHP file does
     * @param Registrations $registrations tells a change that may change what the project
     *                                     registers with Laravel, which is not followed
     * @param list<FileChanges> $files place a change to a file that declares no class, each
     *                                 for its kind of file, such as route files and config
     *                                 files
     */
    public function __construct(
        private ShapeReader $shapes,
        private Registrations $registrations,
        private array $files,
    ) {}

    /**
     * Places each changed file: a migration file as a change of its node, a file of project
     * classes, traits, interfaces and enums as the methods and bodies that behave differently,
     * a route file as a change of each action whose routes changed, a config file as the
     * values that changed, a view file as its view, and a PHP file whose code does the same as
     * cosmetic. A deleted file, the old path of a moved file, a file a declaration was removed
     * from and any other file are unplaced, and so is a file of classes whose changes may
     * change what the project registers with Laravel, such as a service provider, besides
     * the changes placed in it; a file whose mode alone changed is skipped.
     *
     * @param list<FileChange> $changes
     */
    public function locate(Project $project, array $changes, ClassIndex $classes, Graph $graph): ChangeSet
    {
        $nodeFiles = $this->nodeFiles($graph);
        $code = [];
        $nodes = [];
        $unplaced = [];
        $cosmetic = [];
        $config = [];
        $views = [];

        foreach ($changes as $change) {
            if ($change->oldPath !== null) {
                // What was at the old path is gone, as with a deleted file.
                $unplaced[] = $change->oldPath;
            }

            if (! $this->changesContent($change)) {
                continue;
            }

            $versions = $this->versions($project, $change);
            $classesInFile = $change->status === FileStatus::Deleted ? [] : $classes->inFile($change->path);

            if ($versions !== null && CodeTokens::of($versions[0]) === CodeTokens::of($versions[1])) {
                $cosmetic[] = $change->path;
            } elseif ($change->status !== FileStatus::Deleted && isset($nodeFiles[$change->path])) {
                $nodes[] = new NodeChange($nodeFiles[$change->path], new SourceLocation($change->path, $this->positions($change)[0] ?? 1));
            } elseif ($classesInFile === []) {
                $placed = $this->withoutClasses($change, $versions, $classes, $graph);
                array_push($nodes, ...$placed->nodes);
                array_push($unplaced, ...$placed->unplaced);
                array_push($cosmetic, ...$placed->cosmetic);
                array_push($config, ...$placed->config);
                array_push($views, ...$placed->views);
            } else {
                $shapes = $versions === null ? null : $this->shapes($versions);
                $placed = $shapes === null ? $this->wholeClasses($change, $classesInFile) : $this->compared($change, $versions[1], $shapes, $classesInFile);

                if ($shapes !== null && $shapes[1]->lostClassOf($shapes[0])) {
                    // A class that left the file is gone, as with a deleted file.
                    $unplaced[] = $change->path;
                } elseif ($placed === []) {
                    $cosmetic[] = $change->path;
                } elseif (array_any($placed, fn(CodeChange $codeChange): bool => $this->registrations->changedBy($codeChange->class, $codeChange->method, $classes, $project))) {
                    // What the project registers with Laravel may have changed, which the call graph does not show.
                    $unplaced[] = $change->path;
                }

                foreach ($placed as $codeChange) {
                    $code[$codeChange->key()] ??= $codeChange;
                }
            }
        }

        ksort($code, SORT_STRING);
        usort($nodes, static fn(NodeChange $a, NodeChange $b): int => strcmp($a->node->value, $b->node->value));
        sort($unplaced, SORT_STRING);
        sort($cosmetic, SORT_STRING);
        usort($config, static fn(ConfigChange $a, ConfigChange $b): int => strcmp($a->key, $b->key));
        usort($views, static fn(ViewChange $a, ViewChange $b): int => strcmp($a->view, $b->view));

        return new ChangeSet(array_values($code), $nodes, array_values(array_unique($unplaced)), $cosmetic, $config, $views);
    }

    /**
     * Places a file that declares no class through the first kind of file that can place it,
     * such as a route file whose routes alone changed as the actions they route to and a
     * config file as the values that changed; any other file is unplaced.
     *
     * @param array{string, string}|null $versions
     */
    private function withoutClasses(FileChange $change, ?array $versions, ClassIndex $classes, Graph $graph): ChangeSet
    {
        if ($versions === null) {
            return new ChangeSet(unplaced: [$change->path]);
        }

        $file = new FileVersions($change->path, $versions[0], $versions[1], $this->positions($change)[0] ?? 1);

        foreach ($this->files as $kind) {
            $placed = $kind->changes($file, $classes, $graph);

            if ($placed !== null) {
                // The code differs, yet everything it sets stays as it was, such as with an import renamed.
                return $placed->changesCode() ? $placed : new ChangeSet(cosmetic: [$change->path]);
            }
        }

        return new ChangeSet(unplaced: [$change->path]);
    }

    /**
     * @return array{string, string}|null the PHP file before and after the change, where a
     *                                    moved file is new; null for other files, for a file
     *                                    git compared as binary, and for a file that cannot be
     *                                    read or changed again since the diff
     */
    private function versions(Project $project, FileChange $change): ?array
    {
        if ($change->status === FileStatus::Deleted || $change->binary || ! str_ends_with($change->path, '.php')) {
            return null;
        }

        $after = $project->read($change->path);
        $before = $after === null || $change->status === FileStatus::Renamed ? '' : $change->undo($after);

        return $after === null || $before === null ? null : [$before, $after];
    }

    /**
     * @param array{string, string} $versions
     *
     * @return array{FileShape, FileShape}|null the shapes of the file before and after the
     *                                          change; null when the file does not parse now
     */
    private function shapes(array $versions): ?array
    {
        $after = $this->shapes->read($versions[1]);

        // An earlier version that does not parse counts as one without classes.
        return $after === null ? null : [$this->shapes->read($versions[0]) ?? new FileShape(), $after];
    }

    /**
     * @param array{FileShape, FileShape} $shapes
     * @param list<ClassInfo> $classesInFile
     *
     * @return list<CodeChange> the methods and bodies that behave differently, each at its
     *                          first changed line of code
     */
    private function compared(FileChange $change, string $current, array $shapes, array $classesInFile): array
    {
        [$before, $after] = $shapes;
        $outsideChanged = $after->outside !== $before->outside;
        $positions = $this->positions($change);
        $code = CodeTokens::lines($current);
        $placed = [];

        foreach ($classesInFile as $class) {
            $difference = $after->class($class->name)?->differenceFrom($before->class($class->name));
            $declaration = $class->location->line;

            foreach ($difference->methods ?? [] as $method) {
                $lines = $class->methods[$method] ?? null;
                $line = $lines === null ? $declaration : $this->first($positions, $code, $lines->contains(...)) ?? $lines->declaredAt;
                $placed[] = $this->runsAlone($class, $method)
                    ? CodeChange::inMethod($class->name, $method, $this->at($class, $line))
                    : CodeChange::inBody($class->name, $this->at($class, $line));
            }

            if ($difference?->body === true) {
                $line = $this->first($positions, $code, static fn(int $line): bool => $class->lines->contains($line) && $class->methodAt($line) === null);
                $placed[] = CodeChange::inBody($class->name, $this->at($class, $line ?? $declaration));
            } elseif ($outsideChanged) {
                // Code outside the classes, such as declare(strict_types=1), changes how they run.
                $line = $this->first($positions, $code, static fn(int $line): bool => array_all($classesInFile, static fn(ClassInfo $other): bool => ! $other->lines->contains($line)));
                $placed[] = CodeChange::inBody($class->name, $this->at($class, $line ?? $declaration));
            }
        }

        return $placed;
    }

    /**
     * Whether a change to the method reaches only what runs it. The constructor sets up every
     * object of the class, as the defaults of its properties do; a method without a body, in
     * an interface or abstract, runs nothing, and its signature binds every class that
     * implements it.
     */
    private function runsAlone(ClassInfo $class, string $method): bool
    {
        return strtolower($method) !== '__construct'
            && ! array_any($class->abstractMethods, static fn(string $abstract): bool => strcasecmp($abstract, $method) === 0);
    }

    /**
     * @param list<ClassInfo> $classesInFile
     *
     * @return list<CodeChange> a change to the body of every class in the file, for a file
     *                          whose earlier version cannot be rebuilt
     */
    private function wholeClasses(FileChange $change, array $classesInFile): array
    {
        $line = $this->positions($change)[0] ?? null;

        return array_map(
            fn(ClassInfo $class): CodeChange => CodeChange::inBody($class->name, $this->at($class, $line ?? $class->location->line)),
            $classesInFile,
        );
    }

    /**
     * @param list<int> $positions
     * @param array<int, true> $code the lines that hold code
     * @param callable(int): bool $inside
     *
     * @return int|null the first changed line inside, a line of code if there is one
     */
    private function first(array $positions, array $code, callable $inside): ?int
    {
        $lines = array_values(array_filter($positions, $inside));

        return array_find($lines, static fn(int $line): bool => isset($code[$line])) ?? $lines[0] ?? null;
    }

    /**
     * @return list<int> the changed lines of the current file, and for lines only removed, the
     *                   line that took their place
     */
    private function positions(FileChange $change): array
    {
        $positions = [];

        foreach ($change->hunks as $hunk) {
            array_push($positions, ...($hunk->count === 0 ? [$hunk->start + 1] : $hunk->lines()));
        }

        return $positions;
    }

    private function at(ClassInfo $class, int $line): SourceLocation
    {
        return new SourceLocation($class->location->file, $line);
    }

    /**
     * A file whose mode alone changed keeps its content. A moved file changes even with the
     * same content: a migration runs in another order, a class no longer autoloads.
     */
    private function changesContent(FileChange $change): bool
    {
        return $change->status !== FileStatus::Modified || $change->binary || $change->hunks !== [];
    }

    /**
     * @return array<string, NodeId> the file of each migration node => the node
     */
    private function nodeFiles(Graph $graph): array
    {
        $files = [];

        foreach ($graph->nodes(NodeKind::Migration) as $node) {
            if ($node->location !== null) {
                $files[$node->location->file] = $node->id;
            }
        }

        return $files;
    }
}
