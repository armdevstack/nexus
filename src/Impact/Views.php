<?php

declare(strict_types=1);

namespace Nexus\Impact;

use Nexus\Laravel\ViewRender;

/**
 * The views of the project, what each renders in turn, the component classes each uses, and
 * the methods that render them: for a changed view, or changed code a component or the PHP of
 * a view runs, to reach the methods that render the view, itself or through the views that
 * include it, extend it or use it as a component.
 */
final readonly class Views
{
    /**
     * @var array<string, array<string, true>> each view a view names in full => the views that
     *                                          render it in turn
     */
    private array $includersByName;

    /**
     * @var list<array{ViewRender, string}> each render of a name built at runtime, with the view
     *                                      that renders it in turn
     */
    private array $builtNames;

    /**
     * @var array<string, list<string>> each component class, lowercase => the views that use
     *                                  it, sorted
     */
    private array $usersByComponent;

    /**
     * Indexes once which views render each view, for the changes of a run to ask.
     *
     * @param ViewRenderers $renderers the methods of the project that render views
     * @param array<string, list<ViewRender>> $includes each view of the project => the views it
     *                                                  renders in turn: its layout, its
     *                                                  includes, and what its components and
     *                                                  Livewire components render
     * @param array<string, list<string>> $components each view of the project => the classes of
     *                                                the Blade and Livewire components it uses,
     *                                                also through the Blade a component's
     *                                                `render()` returns, whose code Laravel runs
     *                                                as it renders the view
     */
    public function __construct(
        public ViewRenderers $renderers = new ViewRenderers(),
        public array $includes = [],
        public array $components = [],
    ) {
        $byName = [];
        $built = [];

        foreach ($includes as $view => $renders) {
            // A view named as a number, such as errors' 404, is an integer key.
            foreach (array_filter($renders, static fn(ViewRender $render): bool => ! $render->isPrefix) as $render) {
                $byName[$render->name][strval($view)] = true;
            }

            foreach (array_filter($renders, static fn(ViewRender $render): bool => $render->isPrefix) as $render) {
                $built[] = [$render, strval($view)];
            }
        }

        $this->includersByName = $byName;
        $this->builtNames = $built;
        $this->usersByComponent = self::usersByComponent($components);
    }

    /**
     * @return list<non-empty-list<string>> the views from the view to itself and to each view
     *                                      whose rendering renders it, both ends included, along
     *                                      the shortest way, nearest first
     */
    public function rendering(string $view): array
    {
        $chains = [[$view]];
        $seen = [$view => true];

        for ($next = 0; $next < count($chains); $next++) {
            $chain = $chains[$next];
            $unseen = array_filter($this->includersOf($chain[count($chain) - 1]), static fn(string $includer): bool => ! isset($seen[$includer]));

            foreach ($unseen as $includer) {
                $chains[] = [...$chain, $includer];
                $seen[$includer] = true;
            }
        }

        return $chains;
    }

    /**
     * @return list<array{ViewRenderer, ViewRender, list<string>}> each method that renders the
     *                                                             changed view, itself or through
     *                                                             the views that render it, with
     *                                                             its render nearest the change
     *                                                             and the views between, by
     *                                                             declaring class and method
     */
    public function renderersOf(ViewChange $change): array
    {
        $rendering = $this->rendering($change->view);
        $found = [];

        foreach ($this->renderers->byMethod as $renderer) {
            $nearest = $renderer->nearest($rendering);

            if ($nearest !== null) {
                $found[] = [$renderer, ...$nearest];
            }
        }

        return $found;
    }

    /**
     * The change of the view as a change in how it renders.
     */
    public function changeOf(ViewChange $change): RenderingChange
    {
        return new RenderingChange($change->view, $this->rendering($change->view), $change->location);
    }

    /**
     * @param array<string, list<CodeChange>> $changed each component class whose rendering runs
     *                                                changed code => the changes
     *
     * @return list<RenderingChange> a change in how each view that uses such a component
     *                               renders, for each change, by component, then view
     */
    public function componentChanges(array $changed): array
    {
        $found = [];

        foreach ($changed as $class => $changes) {
            foreach ($this->usersByComponent[strtolower($class)] ?? [] as $view) {
                array_push($found, ...$this->changesIn($view, $changes));
            }
        }

        return $found;
    }

    /**
     * @param array<string, list<CodeChange>> $changed each view whose PHP calls a method that
     *                                                runs changed code => the changes
     *
     * @return list<RenderingChange> a change in how each such view renders, for each change, by
     *                               view
     */
    public function callChanges(array $changed): array
    {
        $found = [];

        foreach ($changed as $view => $changes) {
            // A view named as a number, such as errors' 404, is an integer key.
            array_push($found, ...$this->changesIn(strval($view), $changes));
        }

        return $found;
    }

    /**
     * @param list<CodeChange> $changes code the view runs as it renders
     *
     * @return list<RenderingChange> a change in how the view renders for each change
     */
    private function changesIn(string $view, array $changes): array
    {
        $rendering = $this->rendering($view);

        return array_map(static fn(CodeChange $change): RenderingChange => new RenderingChange($view, $rendering, $change->location, [$change->id()]), $changes);
    }

    /**
     * @param array<string, list<string>> $components
     *
     * @return array<string, list<string>>
     */
    private static function usersByComponent(array $components): array
    {
        $users = [];

        foreach ($components as $view => $classes) {
            foreach ($classes as $class) {
                // A view named as a number, such as errors' 404, is an integer key.
                $users[strtolower($class)][] = strval($view);
            }
        }

        return array_map(static function (array $views): array {
            sort($views, SORT_STRING);

            return $views;
        }, $users);
    }

    /**
     * @return list<string> the views that render the view in turn, sorted
     */
    private function includersOf(string $view): array
    {
        $includers = [
            ...array_map(strval(...), array_keys($this->includersByName[$view] ?? [])),
            ...array_map(static fn(array $built): string => $built[1], array_filter($this->builtNames, static fn(array $built): bool => $built[0]->renders($view))),
        ];
        $includers = array_values(array_unique($includers));
        sort($includers, SORT_STRING);

        return $includers;
    }
}
