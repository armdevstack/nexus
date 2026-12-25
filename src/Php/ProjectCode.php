<?php

declare(strict_types=1);

namespace Nexus\Php;

use Nexus\Project\Project;
use Override;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\Enum_;
use PhpParser\Node\Stmt\Trait_;

/**
 * The code of the project's classes for one analysis, each class read once, when first asked
 * for.
 */
final class ProjectCode implements BuildableClasses
{
    /**
     * @var array<string, DeclaredClass|null> by lowercase class name
     */
    private array $declared = [];

    /**
     * @var array<string, ClassCode> by lowercase class name
     */
    private array $classes = [];

    /**
     * @var array<string, list<ReachedMethod>> by lowercase class name and kind of handover
     */
    private array $dispatched = [];

    /**
     * @var array<string, list<ReachedMethod>> by lowercase class name and method, and whether
     *                                         the call is static
     */
    private array $onCall = [];

    /**
     * @param ClassSource $source reads the declaration of each class from its file
     * @param FrameworkCalls $framework tells the objects code asks the framework for and hands
     *                                  it to run
     * @param ClassIndex $index the project classes of the analysis, which tell where each class,
     *                          its traits and its parents are declared
     * @param ContainerBindings $container what the service container builds in the project,
     *                                     for the objects it gives and those of facades
     * @param DispatchRuns $dispatch what the framework runs for an object handed to it
     */
    public function __construct(
        private readonly ClassSource $source,
        private readonly FrameworkCalls $framework,
        private readonly Project $project,
        private readonly ClassIndex $index,
        private readonly ContainerBindings $container,
        private readonly DispatchRuns $dispatch,
    ) {}

    /**
     * The code of the class or enum, its traits and its project parents, read when first asked
     * for and kept. A class or trait whose file no longer parses gives no method; for a name
     * the index holds no class or enum under, it is empty.
     */
    public function classCode(string $class): ClassCode
    {
        if (! isset($this->classes[strtolower($class)])) {
            $declared = [];

            foreach ($this->index->parts($class) as $part) {
                $code = $this->declared($part);

                if ($code !== null) {
                    $declared[strtolower($part->name)] ??= $code;
                }
            }

            $this->classes[strtolower($class)] = new ClassCode($class, $this->index, $declared, $this->framework);
        }

        return $this->classes[strtolower($class)];
    }

    /**
     * @param string $type a class, an interface, an enum, or a name the service container binds
     *
     * @return list<string> the project classes and enums an object of the type can be: the
     *                      class itself; for an abstract class, the concrete classes that
     *                      extend it; for an interface, the concrete classes and enums that
     *                      implement it; for an enum, the enum, whose cases are its objects;
     *                      and those of each class the container may build in its place
     */
    #[Override]
    public function classesOf(string $type): array
    {
        $classes = array_map($this->declaredClassesOf(...), [$type, ...$this->container->boundTo($type)]);

        return array_values(array_unique(array_merge(...$classes)));
    }

    /**
     * @return string the class or enum as the project declares it, the name PHP gives its
     *                objects, such as `get_class()` returns; the name as given for one outside
     *                the project
     */
    public function declaredName(string $class): string
    {
        return $this->index->declaration($class)->name ?? $class;
    }

    /**
     * @return string|null what a static call on the class asks the service container for, when
     *                     the class is a facade
     */
    public function facadeRoot(string $class): ?string
    {
        return $this->container->facadeRoot($class);
    }

    /**
     * @param string $class the class of an object handed to the framework
     * @param HandoverKind $kind how it is handed over
     *
     * @return list<ReachedMethod> the methods of the project the framework may run for it,
     *                             found when first asked for and kept, as many places hand
     *                             the framework objects of one class
     */
    public function dispatchedMethods(string $class, HandoverKind $kind): array
    {
        return $this->dispatched[strtolower($class) . ' ' . $kind->value] ??= $this->reached($this->dispatch->runFor($class, $kind, $this->index, $this));
    }

    /**
     * @param string $class the class of the object a call is made on, of the class a static
     *                      call is made on, or of the objects of the query it is made on
     * @param string $method the method called, which the project does not declare for the class
     *
     * @return list<ReachedMethod> the methods of the project the framework may run as the call
     *                             runs, such as the observers of a model it saves, found when
     *                             first asked for and kept
     */
    public function runsOnCall(string $class, string $method, CalledOn $on): array
    {
        $key = strtolower("{$class}::{$method}") . " {$on->value}";

        return $this->onCall[$key] ??= $this->reached($this->dispatch->onCalled($class, $method, $on, $this->index, $this));
    }

    /**
     * @return list<ReachedMethod> the methods of the project the framework runs on the objects
     *                             the method returns, when it runs the method itself, such as
     *                             `handle()` of each middleware a job's `middleware()` returns
     */
    public function returnedMethods(ReachedMethod $method): array
    {
        if ($method->method->returned === []) {
            return [];
        }

        $runs = $this->dispatch->onReturned($method->class, $method->method->name, $this->index);
        $reached = [];

        foreach ($method->method->returned as $class) {
            array_push($reached, ...array_map(fn(string $run): ?ReachedMethod => $this->classCode($class)->method($run), $runs));
        }

        return array_values(array_filter($reached, static fn(?ReachedMethod $reached): bool => $reached !== null));
    }

    /**
     * Whether the project declares an enum with the name, whose cases are the objects its
     * constants hold.
     */
    public function isEnum(string $name): bool
    {
        return $this->index->isEnum($name);
    }

    /**
     * @return list<string> the project classes and enums an object of the declared type can be
     */
    private function declaredClassesOf(string $type): array
    {
        if ($this->index->isEnum($type)) {
            return [$this->index->declaration($type)->name ?? $type];
        }

        $class = $this->index->find($type);
        $concrete = $class?->isAbstract === true ? $this->index->concreteSubclasses($class->name) : [];

        if ($class !== null) {
            return $concrete === [] ? [$class->name] : array_map(static fn(ClassInfo $subclass): string => $subclass->name, $concrete);
        }

        return array_map(static fn(ClassInfo $class): string => $class->name, $this->index->implementations($type));
    }

    private function declared(ClassInfo $class): ?DeclaredClass
    {
        $key = strtolower($class->name);

        if (! array_key_exists($key, $this->declared)) {
            $node = $this->source->declaration($this->project, $class);
            // An interface has no code to run; a file that no longer parses or declares the
            // class gives none, and the class indexer, which read it a moment ago, reports it.
            $this->declared[$key] = $node instanceof Class_ || $node instanceof Trait_ || $node instanceof Enum_ ? DeclaredClass::fromNode($class, $node, $this->framework, $this->index) : null;
        }

        return $this->declared[$key];
    }

    /**
     * @param list<FrameworkRun> $runs
     *
     * @return list<ReachedMethod> the method of each run that the project declares for its
     *                             class, or the closures the method hands the framework to
     *                             keep under the name of the run
     */
    private function reached(array $runs): array
    {
        $reached = array_map(
            fn(FrameworkRun $run): array => $run->kept === null ? array_filter([$this->classCode($run->class)->method($run->method)]) : $this->classCode($run->class)->keptClosures($run->method, $run->kept),
            $runs,
        );

        return array_merge(...$reached);
    }
}
