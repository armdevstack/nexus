<?php

declare(strict_types=1);

namespace Nexus\Impact;

use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Laravel\BladeCall;
use Nexus\Laravel\BladeCalls;
use Nexus\Laravel\CollectionMethods;
use Nexus\Php\CallGraph;
use Nexus\Php\ClassIndex;
use Nexus\Php\ClassInfo;
use Nexus\Php\ReachedMethod;
use Nexus\Project\Project;

/**
 * Reads once, for the code changes of an impact run, the methods of the project the views call
 * and the code each may run. A view does not say the class of the object it calls a method on,
 * so a call on an object may run the method of the name of each class and enum of the project
 * that has one, public and not static, but for the names of the methods of Laravel's
 * collections, the objects views call methods on most, which are taken for calls on a
 * collection; a static call runs the method of the class it names.
 */
final readonly class ViewCallsReader
{
    /**
     * @param ViewSources $sources reads the source of each view
     * @param BladeCalls $calls reads the methods a view calls
     */
    public function __construct(
        private ViewSources $sources,
        private BladeCalls $calls,
    ) {}

    /**
     * Notes the view files it cannot read, as `ViewSources` does.
     *
     * @param CallGraph $graph the calls of the project, from the methods the views call on
     */
    public function read(Project $project, ClassIndex $classes, CallGraph $graph, DiagnosticScope $diagnostics): ViewCalls
    {
        $made = array_map(fn(array $source): array => $this->calls->in($source[1]), $this->sources->read($project, $diagnostics));
        $byName = self::objectMethods($classes);
        $reached = [];

        foreach (array_merge(...array_values($made)) as $call) {
            $reached[$call->key()] ??= self::reached($call, $byName, $classes, $graph);
        }

        $reached = array_filter($reached, static fn(array $methods): bool => $methods !== []);
        $views = array_map(static fn(array $calls): array => array_values(array_filter(
            array_unique(array_map(static fn(BladeCall $call): string => $call->key(), $calls)),
            static fn(string $key): bool => isset($reached[$key]),
        )), $made);

        return new ViewCalls(array_filter($views, static fn(array $calls): bool => $calls !== []), $reached);
    }

    /**
     * @return array<string, list<string>> each public method of the project that is not static,
     *                                     lowercase => the classes and enums that have one,
     *                                     whose objects a view may call it on
     */
    private static function objectMethods(ClassIndex $classes): array
    {
        $byName = [];

        foreach ([...array_filter($classes->all(), static fn(ClassInfo $class): bool => ! $class->isAbstract), ...$classes->enums()] as $class) {
            foreach ($classes->objectMethods($class->name) as $method) {
                $byName[strtolower($method)][] = $class->name;
            }
        }

        return $byName;
    }

    /**
     * @param array<string, list<string>> $byName as {@see objectMethods()} gives them
     *
     * @return list<ReachedMethod> the methods of the project the call may run and those they
     *                             reach
     */
    private static function reached(BladeCall $call, array $byName, ClassIndex $classes, CallGraph $graph): array
    {
        $declared = $call->class === null ? null : $classes->declaration($call->class);
        $runOn = match (true) {
            $declared !== null => [$declared->name],
            $call->class !== null, CollectionMethods::has($call->method) => [],
            default => $byName[strtolower($call->method)] ?? [],
        };

        return array_merge(...array_map(static fn(string $class): array => $graph->reach($class, $call->method), $runOn));
    }
}
