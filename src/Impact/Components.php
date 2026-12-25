<?php

declare(strict_types=1);

namespace Nexus\Impact;

use Nexus\Php\ClassIndex;
use Nexus\Php\ReachedMethod;

/**
 * The component classes of the project, each with the methods Laravel runs of it as a view
 * renders the component and the methods they reach, for a change in that code to reach the
 * views that use the component.
 */
final readonly class Components
{
    /**
     * @param array<string, list<ReachedMethod>> $reached each component class, as the project
     *                                                    declares it => the methods Laravel
     *                                                    runs of it and those they reach
     */
    public function __construct(
        public array $reached = [],
    ) {}

    /**
     * @return array<string, non-empty-list<CodeChange>> each component class whose rendering
     *                                                   runs changed code => the changes, each
     *                                                   once: a changed method it reaches, and
     *                                                   the changed body of a class it runs on
     *                                                   or names, a model among them, since no
     *                                                   edge of the graph takes a model a
     *                                                   component uses to the views
     */
    public function changedBy(CodeChanges $code, ClassIndex $classes): array
    {
        $changed = [];

        foreach ($this->reached as $class => $reached) {
            $changes = $code->runBy($reached, $classes);

            if ($changes !== []) {
                $changed[$class] = $changes;
            }
        }

        return $changed;
    }
}
