<?php

declare(strict_types=1);

namespace Nexus\Impact;

use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Php\CallGraph;
use Nexus\Php\ClassIndex;
use Nexus\Project\Project;

/**
 * Reads once the views of the project and the methods that render them, for the view changes
 * of an impact run to reach them.
 */
final readonly class ViewsReader
{
    /**
     * @param ViewRenderersReader $renderers reads which methods render which views
     * @param BladeViewsReader $blades reads what each view renders in turn
     */
    public function __construct(
        private ViewRenderersReader $renderers,
        private BladeViewsReader $blades,
    ) {}

    /**
     * Notes each changed view that no method Nexus reads renders, itself or through other
     * views, so that its change reaches no action.
     *
     * @param CallGraph $calls the calls of the project, from a component's `render()` on
     * @param list<ViewChange> $changes the changed views of the run
     */
    public function read(ClassIndex $classes, Project $project, CallGraph $calls, DiagnosticScope $diagnostics, array $changes = []): Views
    {
        $renderers = $this->renderers->read($classes, $project, $diagnostics);
        $renderings = $this->blades->read($project, $classes, $renderers, $calls, $diagnostics);
        $views = new Views(
            $renderers,
            array_map(static fn(BladeRendering $rendering): array => $rendering->views, $renderings),
            array_map(static fn(BladeRendering $rendering): array => $rendering->components, $renderings),
        );

        foreach (array_filter($changes, static fn(ViewChange $change): bool => $views->renderersOf($change) === []) as $change) {
            $diagnostics->notice(
                "No method Nexus reads renders the view {$change->view}, itself or through other views, so its change reaches no action. A route closure, Route::view(), the framework (an error page, a mail) or a package may render it.",
                $change->location,
            );
        }

        return $views;
    }
}
