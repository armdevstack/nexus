<?php

declare(strict_types=1);

namespace Nexus\Impact;

use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Graph\SourceLocation;
use Nexus\Laravel\ComponentTemplates;
use Nexus\Laravel\ViewRenders;
use Nexus\Php\ClassIndex;
use Nexus\Php\ClassInfo;
use Nexus\Php\ClassSource;
use Nexus\Project\Project;

/**
 * Reads once which methods of the project render which views, for the view changes of an
 * impact run to reach them, and the strings each `render()` returns, for the components.
 */
final readonly class ViewRenderersReader
{
    /**
     * @param ClassSource $source reads the code of each class, trait and enum
     * @param ViewRenders $renders finds the views code renders
     * @param ComponentTemplates $templates reads the strings a `render()` returns
     */
    public function __construct(
        private ClassSource $source,
        private ViewRenders $renders,
        private ComponentTemplates $templates,
    ) {}

    /**
     * Notes each render of a view whose name is built with no written text, at its line: any
     * view change then reaches its method.
     */
    public function read(ClassIndex $classes, Project $project, DiagnosticScope $diagnostics): ViewRenderers
    {
        $byMethod = [];

        foreach ([...$classes->all(), ...$classes->traits(), ...$classes->enums()] as $class) {
            foreach ($this->renderers($project, $class) as $renderer) {
                $byMethod[strtolower("{$renderer->class}::{$renderer->method}")] = $renderer;
                $this->noteUnknownNames($renderer, $class, $diagnostics);
            }
        }

        ksort($byMethod, SORT_STRING);

        return new ViewRenderers($byMethod);
    }

    /**
     * @return list<ViewRenderer> the methods of the declaration that render views or return
     *                            the template of a component; a file whose text holds none of
     *                            the words either needs is not parsed
     */
    private function renderers(Project $project, ClassInfo $class): array
    {
        $code = $project->read($class->location->file);

        if ($code !== null && ! $this->renders->mayRender($code) && ! $this->templates->mayHold($code)) {
            return [];
        }

        $renderers = [];

        foreach ($this->source->declaration($project, $class)?->getMethods() ?? [] as $method) {
            $renders = $this->renders->in($method);
            $templates = $this->templates->of($method);

            if ($renders !== [] || $templates !== []) {
                $renderers[] = new ViewRenderer($class->name, $method->name->toString(), $renders, $templates);
            }
        }

        return $renderers;
    }

    private function noteUnknownNames(ViewRenderer $renderer, ClassInfo $class, DiagnosticScope $diagnostics): void
    {
        foreach ($renderer->renders as $render) {
            if ($render->isPrefix && $render->name === '') {
                $diagnostics->notice(
                    "{$renderer->class}::{$renderer->method}() renders a view whose name is built at runtime. A change to any view counts as reaching it.",
                    new SourceLocation($class->location->file, $render->line),
                );
            }
        }
    }
}
