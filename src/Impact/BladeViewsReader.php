<?php

declare(strict_types=1);

namespace Nexus\Impact;

use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Laravel\BladeComponents;
use Nexus\Laravel\BladeComponentScope;
use Nexus\Laravel\BladeReferences;
use Nexus\Laravel\BladeView;
use Nexus\Laravel\LivewireComponents;
use Nexus\Php\CallGraph;
use Nexus\Php\ClassIndex;
use Nexus\Project\Project;

/**
 * Reads the views of the project and what each renders in turn: the views its directives
 * render, and what its Blade and Livewire components render, with the classes of those
 * components.
 */
final readonly class BladeViewsReader
{
    /**
     * @param ViewSources $sources reads the source of each view
     * @param BladeReferences $references reads what a view refers to
     * @param BladeComponents $components finds what a component tag stands for
     * @param AnonymousComponentPathsReader $paths reads the directories registered for
     *                                             anonymous components
     * @param LivewireComponents $livewire finds the class of a Livewire component
     */
    public function __construct(
        private ViewSources $sources,
        private BladeReferences $references,
        private BladeComponents $components,
        private AnonymousComponentPathsReader $paths,
        private LivewireComponents $livewire,
    ) {}

    /**
     * Notes what it cannot follow, as `BladeRenders` does, and each directory registered for
     * anonymous components that Nexus cannot follow.
     *
     * @param ViewRenderers $renderers the methods that render views, for what a component class
     *                                 renders
     * @param CallGraph $calls the calls of the project, from a component's `render()` on
     *
     * @return array<string, BladeRendering> each view of the project => what it renders in
     *                                       turn, sorted by view
     */
    public function read(Project $project, ClassIndex $classes, ViewRenderers $renderers, CallGraph $calls, DiagnosticScope $diagnostics): array
    {
        $blades = $this->blades($project, $diagnostics);
        $scope = new BladeComponentScope($project->appNamespace(), $classes, array_fill_keys(array_keys($blades), true), $this->paths->read($classes, $project, $diagnostics));
        $renders = new BladeRenders($this->components, $this->livewire, $scope, $renderers, $calls, $this->references, $diagnostics);

        return array_map(static fn(array $blade): BladeRendering => $renders->of($blade[1], $blade[0]), $blades);
    }

    /**
     * @return array<string, array{string, BladeView}> each view by name => its file and what it
     *                                                 refers to, sorted by name
     */
    private function blades(Project $project, DiagnosticScope $diagnostics): array
    {
        return array_map(fn(array $source): array => [$source[0], $this->references->in($source[1])], $this->sources->read($project, $diagnostics));
    }
}
