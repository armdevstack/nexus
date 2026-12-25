<?php

declare(strict_types=1);

namespace Nexus\Impact;

use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Graph\SourceLocation;
use Nexus\Laravel\BladeComponent;
use Nexus\Laravel\BladeComponents;
use Nexus\Laravel\BladeComponentScope;
use Nexus\Laravel\BladeReferences;
use Nexus\Laravel\BladeView;
use Nexus\Laravel\ComponentTemplate;
use Nexus\Laravel\LivewireComponent;
use Nexus\Laravel\LivewireComponents;
use Nexus\Laravel\ViewRender;
use Nexus\Php\CallGraph;
use Nexus\Php\ReachedMethod;

/**
 * What the Blade of one project renders in turn: the views its directives and its PHP render,
 * and what its Blade and Livewire components render, the Blade a component's `render()`
 * returns among them, with the classes of those components. It stays inside one reading of
 * the views, and notes what it cannot follow once, where it is first met.
 */
final class BladeRenders
{
    private const string RENDER = 'render';

    /**
     * @var array<string, true> the notices already given, by message
     */
    private array $noted = [];

    /**
     * @param BladeComponents $components finds what a component tag stands for
     * @param LivewireComponents $livewire finds the class of a Livewire component
     * @param BladeComponentScope $scope what the components of the project are looked up in
     * @param ViewRenderers $renderers the methods of the project that render views, and the
     *                                 strings each `render()` returns
     * @param CallGraph $calls the calls of the project, from a component's `render()` on
     * @param BladeReferences $references reads what the Blade a component returns refers to
     */
    public function __construct(
        private readonly BladeComponents $components,
        private readonly LivewireComponents $livewire,
        private readonly BladeComponentScope $scope,
        private readonly ViewRenderers $renderers,
        private readonly CallGraph $calls,
        private readonly BladeReferences $references,
        private readonly DiagnosticScope $diagnostics,
    ) {}

    /**
     * Notes a directive or PHP Nexus cannot read, a view rendered by a name built at runtime,
     * and a component Nexus cannot find in the project, once.
     *
     * @param string $path the file the Blade is in
     * @param int $firstLine the line of the file the Blade starts on
     * @param list<string> $within the component classes, lowercase, whose Blade holds this
     *                             Blade, which it does not render again
     *
     * @return BladeRendering the views the Blade renders, itself or through its components,
     *                        and the classes of those components
     */
    public function of(BladeView $blade, string $path, int $firstLine = 1, array $within = []): BladeRendering
    {
        $at = static fn(int $line): SourceLocation => new SourceLocation($path, $firstLine + $line - 1);
        $rendering = new BladeRendering(array_map(static fn(ViewRender $render): ViewRender => $render->withLine($firstLine + $render->line - 1), $blade->views));

        foreach ($blade->components as $component) {
            $found = $this->ofTag($component, $firstLine + $component->line - 1, $within);

            if ($found === null) {
                $this->noteOnce("Cannot find the class or view of {$component->written()} in the project; what it renders is not followed.", $at($component->line));
            } else {
                $rendering = $rendering->with($found);
            }
        }

        foreach ($blade->livewire as $component) {
            $found = $this->ofLivewire($component, $firstLine + $component->line - 1, $within);

            if ($found === null) {
                $this->noteOnce("Cannot find the class of the Livewire component {$component->name} in the project; what it renders is not followed.", $at($component->line));
            } else {
                $rendering = $rendering->with($found);
            }
        }

        foreach ($blade->unread as $line) {
            $this->diagnostics->notice('Cannot read the PHP of this Blade directive, block or echo; the view it renders is not followed.', $at($line));
        }

        foreach (array_filter($blade->views, static fn(ViewRender $render): bool => $render->isPrefix && $render->name === '') as $render) {
            $this->diagnostics->notice('This view renders a view whose name is built at runtime. A change to any view counts as reaching it.', $at($render->line));
        }

        return $rendering;
    }

    /**
     * @param int $line the line of the file that uses the component
     * @param list<string> $within see `of()`
     *
     * @return BladeRendering|null what the component renders: its anonymous view, or its class
     *                             and what the class renders; null for a component Nexus
     *                             cannot find in the project
     */
    private function ofTag(BladeComponent $component, int $line, array $within): ?BladeRendering
    {
        $definition = $this->components->definition($component, $this->scope);

        return match (true) {
            $definition === null => null,
            $definition->class !== null => new BladeRendering(components: [$definition->class])->with($this->classRenders($definition->class, true, $within)),
            default => new BladeRendering([new ViewRender((string) $definition->view, false, $line)]),
        };
    }

    /**
     * @param int $line the line of the file that embeds the component
     * @param list<string> $within see `of()`
     *
     * @return BladeRendering|null what the component renders: its class, and what the class
     *                             renders or the view Livewire shows for a class without
     *                             `render()`; null for a component whose class Nexus cannot
     *                             find in the project
     */
    private function ofLivewire(LivewireComponent $component, int $line, array $within): ?BladeRendering
    {
        $class = $this->livewire->classOf($component->name, $this->scope->appNamespace, $this->scope->classes);

        if ($class === null) {
            return null;
        }

        $rendered = $this->calls->reach($class, self::RENDER) === []
            ? new BladeRendering([new ViewRender($this->livewire->defaultView($component->name), false, $line)])
            : $this->classRenders($class, false, $within);

        return new BladeRendering(components: [$class])->with($rendered);
    }

    /**
     * Notes a class whose `render()` renders no view Nexus can read and returns no string.
     *
     * @param bool $namesViews whether a string `render()` returns names a view when the project
     *                         has one of that name, as for a Blade component; Livewire takes
     *                         each as Blade
     * @param list<string> $within see `of()`
     *
     * @return BladeRendering what the methods the class's `render()` reaches render, and what
     *                        the strings it returns render
     */
    private function classRenders(string $class, bool $namesViews, array $within): BladeRendering
    {
        $key = strtolower($class);
        $reached = in_array($key, $within, true) ? [] : $this->calls->reach($class, self::RENDER);
        $templates = $reached === [] ? [] : $this->renderers->of($reached[0]->method->key())->templates ?? [];
        $rendering = new BladeRendering(array_merge(...array_map(fn(ReachedMethod $reached): array => $this->renderers->of($reached->method->key())->renders ?? [], $reached)))
            ->with(...array_map(fn(ComponentTemplate $template): BladeRendering => $this->templateRenders($template, $reached[0], $namesViews, [...$within, $key]), $templates));

        if ($rendering->views === [] && $templates === [] && ! in_array($key, $within, true)) {
            $info = $this->scope->classes->find($class);
            $this->noteOnce("Cannot tell which view {$class}::render() renders; what the component renders is not followed.", $info?->location);
        }

        return $rendering;
    }

    /**
     * @param ReachedMethod $render the `render()` that returns the string
     * @param list<string> $within see `of()`
     *
     * @return BladeRendering the view the string names, or what its Blade renders
     */
    private function templateRenders(ComponentTemplate $template, ReachedMethod $render, bool $namesViews, array $within): BladeRendering
    {
        if ($namesViews && isset($this->scope->views[$template->text])) {
            return new BladeRendering([new ViewRender($template->text, false, $template->line)]);
        }

        return $this->of($this->references->in($template->text), $render->method->owner->location->file, $template->line, $within);
    }

    private function noteOnce(string $message, ?SourceLocation $location): void
    {
        if (! isset($this->noted[$message])) {
            $this->noted[$message] = true;
            $this->diagnostics->notice($message, $location);
        }
    }
}
