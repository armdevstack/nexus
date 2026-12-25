<?php

declare(strict_types=1);

namespace Nexus\Impact;

use Nexus\Laravel\HandlerMethods;
use Nexus\Php\CallGraph;
use Nexus\Php\ClassIndex;

/**
 * Reads once, for the code changes of an impact run, the component classes of the project and
 * the code Laravel runs of each as a view renders the component.
 */
final readonly class ComponentsReader
{
    /**
     * @param HandlerMethods $methods tells the methods Laravel runs of a component
     */
    public function __construct(
        private HandlerMethods $methods,
    ) {}

    /**
     * @param CallGraph $calls the calls of the project, from the methods Laravel runs on
     */
    public function read(ClassIndex $classes, CallGraph $calls): Components
    {
        $reached = [];

        foreach ($classes->all() as $class) {
            $methods = $this->methods->forComponent($class->name, $classes);

            if ($methods !== []) {
                $reached[$class->name] = $calls->reachAll($class->name, $methods);
            }
        }

        return new Components($reached);
    }
}
