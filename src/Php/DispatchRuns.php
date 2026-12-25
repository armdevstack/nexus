<?php

declare(strict_types=1);

namespace Nexus\Php;

/**
 * Tells the methods the framework runs for an object handed to it, such as the `handle()` of
 * a job, the methods of a mail that build it, or the listeners of an event, and for a call of
 * a method the framework declares, such as the observers of a model the call saves.
 */
interface DispatchRuns
{
    /**
     * @param string $class the class of the object handed over
     * @param HandoverKind $kind how it is handed over
     * @param BuildableClasses $built tells the classes the framework may build an object of,
     *                                such as a listener, through the service container
     *
     * @return list<FrameworkRun> each method the framework may run for the object, once,
     *                            whether or not the class has it; none for an object the
     *                            framework runs nothing of
     */
    public function runFor(string $class, HandoverKind $kind, ClassIndex $classes, BuildableClasses $built): array;

    /**
     * @param string $class the class of the object the method runs on
     *
     * @return list<string> the methods the framework runs on each object the method returns,
     *                      when the framework runs the method itself, such as `handle()` of
     *                      each middleware a job's `middleware()` returns; none for a method
     *                      whose result the framework runs nothing of
     */
    public function onReturned(string $class, string $method, ClassIndex $classes): array;

    /**
     * @param string $class the class of the object the call is made on, of the class it is
     *                      made on for a static call, or of the objects of the query
     * @param string $method the method called, which the project does not declare for the
     *                       class
     * @param CalledOn $on whether the call is made on the class, on an object or on a query
     * @param BuildableClasses $built tells the classes the framework may build an object of,
     *                                such as a listener, through the service container
     *
     * @return list<FrameworkRun> each method the framework may run as the call runs, once,
     *                            whether or not its class has it; none for a call that runs
     *                            nothing of the project
     */
    public function onCalled(string $class, string $method, CalledOn $on, ClassIndex $classes, BuildableClasses $built): array;
}
