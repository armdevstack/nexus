<?php

declare(strict_types=1);

namespace Nexus\Impact;

use Nexus\Graph\SourceLocation;

/**
 * A change in how a view renders, with the views whose rendering renders it in turn: a change
 * to the file of the view, or to code that a component class its Blade uses runs.
 */
final readonly class RenderingChange
{
    /**
     * @param list<non-empty-list<string>> $rendering the views from the view to itself and to
     *                                                each view whose rendering renders it,
     *                                                nearest first
     * @param SourceLocation $location the first changed line
     * @param list<string> $cause the steps of a path before the views: none for a changed view,
     *                            the change of code for a component class
     */
    public function __construct(
        public string $view,
        public array $rendering,
        public SourceLocation $location,
        public array $cause = [],
    ) {}
}
