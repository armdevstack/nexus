<?php

declare(strict_types=1);

namespace Nexus\Discovery\Resource;

use Nexus\Analysis\AnalysisContext;
use Nexus\Analysis\Collector;
use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Graph\Confidence;
use Nexus\Graph\Edge;
use Nexus\Graph\EdgeKind;
use Nexus\Graph\Node;
use Nexus\Graph\NodeId;
use Nexus\Graph\NodeKind;
use Nexus\Graph\SourceLocation;
use Nexus\Laravel\ApiResources;
use Nexus\Laravel\HandlerMethods;
use Nexus\Laravel\ResourceCreations;
use Nexus\Php\ClassInfo;
use Nexus\Php\DocMixins;
use Nexus\Php\PhpFileParser;
use Nexus\Php\UnparsableFile;
use Override;

/**
 * Adds the project's API resources to the graph, each linked to the models it wraps. The
 * links come from what ties a resource to a model: the resource a model's `toResource()`
 * picks, a `@mixin` tag of the resource, and the places that create the resource from a
 * query of a model or a parameter declared with one. Runs after the model collector, whose
 * models it links to.
 */
final readonly class ResourceCollector implements Collector
{
    /**
     * @param ApiResources $resources tells which classes are resources and which resource a
     *                                model picks
     * @param DocMixins $mixins reads the `@mixin` tags of a resource
     * @param ResourceCreations $creations finds where code creates resources and from what
     * @param CodeFiles $files lists the files of the project whose code may create resources
     * @param PhpFileParser $parser parses those files
     * @param HandlerMethods $handlers tells the methods Laravel runs on a resource it sends,
     *                                 which a node keeps, as it keeps those of a job
     */
    public function __construct(
        private ApiResources $resources,
        private DocMixins $mixins,
        private ResourceCreations $creations,
        private CodeFiles $files,
        private PhpFileParser $parser,
        private HandlerMethods $handlers,
    ) {}

    /**
     * The source of its diagnostics, such as the notice for a resource Nexus links to no
     * model.
     */
    #[Override]
    public function name(): string
    {
        return 'resources';
    }

    /**
     * False: resources are read from the project's source, never loaded.
     */
    #[Override]
    public function runsProjectCode(): bool
    {
        return false;
    }

    /**
     * Adds a node for each resource of the project and a `wraps` edge to each model it is
     * tied to. A resource tied to no model is reported, with how many of the places that
     * create it pass something Nexus cannot read.
     */
    #[Override]
    public function collect(AnalysisContext $context): void
    {
        $resources = array_values(array_filter($context->classes->all(), fn(ClassInfo $class): bool => $this->resources->isResource($context->classes, $class)));

        if ($resources === []) {
            return;
        }

        $diagnostics = $context->diagnostics->scope($this->name());
        $links = new ResourceLinks();
        $this->linkModels($context, $links);
        $this->linkMixins($context, $resources, $links);
        // A resource whose constructor wraps something else is not tied to what it is created with.
        $wrapping = array_values(array_filter($resources, fn(ClassInfo $resource): bool => $this->resources->wrapsWhatItIsGiven($context->project, $context->classes, $resource->name)));
        $this->linkCreations($context, $wrapping, $links, $diagnostics);

        foreach ($resources as $resource) {
            $this->addResource($resource, in_array($resource, $wrapping, true), $links, $context, $diagnostics);
        }
    }

    /**
     * The resource each model's `toResource()` picks: certain when a `#[UseResource]` names
     * it, inferred from Laravel's naming rule otherwise.
     */
    private function linkModels(AnalysisContext $context, ResourceLinks $links): void
    {
        foreach ($context->graph->nodes(NodeKind::Model) as $model) {
            $resource = $this->resources->forModel($context->classes, $model->label);

            if ($resource !== null) {
                $links->add($resource->resource, $model->label, $resource->declared ? Confidence::Certain : Confidence::Inferred, $resource->location);
            }
        }
    }

    /**
     * @param list<ClassInfo> $resources
     */
    private function linkMixins(AnalysisContext $context, array $resources, ResourceLinks $links): void
    {
        foreach ($resources as $resource) {
            foreach ($this->mixins->of($context->project, $resource) as $class => $location) {
                $model = $context->classes->find($class);

                if ($model !== null && $context->graph->hasNode(NodeId::model($model->name))) {
                    $links->add($resource->name, $model->name, Confidence::Certain, $location);
                }
            }
        }
    }

    /**
     * Reads the files that name a resource for the places that create one. A file that cannot
     * be read or parsed is reported: the places in it are not read.
     *
     * @param list<ClassInfo> $resources
     */
    private function linkCreations(AnalysisContext $context, array $resources, ResourceLinks $links, DiagnosticScope $diagnostics): void
    {
        $names = [];

        foreach ($resources as $resource) {
            $names[strtolower($resource->name)] = $resource->name;
        }

        $shortNames = array_values(array_unique(array_map(static fn(string $name): string => strtolower(substr($name, (int) strrpos($name, '\\') + 1)), $names)));

        foreach ($this->files->of($context->project, $context->classes, $diagnostics) as $file) {
            $code = $context->project->read($file);

            if ($code === null) {
                $diagnostics->notice("Cannot read {$file}, so the places in it that may create a resource are not read.", new SourceLocation($file, 1));

                continue;
            }

            // Only a file that names a resource can create one, so the others are not parsed.
            if ($this->namesAny($code, $shortNames)) {
                $this->linkFile($context, $file, $code, $names, $links, $diagnostics);
            }
        }
    }

    /**
     * Whether the code names one of the short class names, as any of its words, in any case.
     * Its words are read once, so the cost follows the size of the code alone.
     *
     * @param list<string> $shortNames lowercase
     */
    private function namesAny(string $code, array $shortNames): bool
    {
        preg_match_all('/[a-z_\x80-\xff][a-z0-9_\x80-\xff]*/i', $code, $words);
        $named = array_change_key_case(array_flip($words[0]));

        return array_any($shortNames, static fn(string $name): bool => isset($named[$name]));
    }

    /**
     * @param array<string, string> $names lowercase name => resource, for every resource
     */
    private function linkFile(AnalysisContext $context, string $file, string $code, array $names, ResourceLinks $links, DiagnosticScope $diagnostics): void
    {
        try {
            $statements = $this->parser->parseCode($code);
        } catch (UnparsableFile $exception) {
            $diagnostics->notice("{$exception->getMessage()}; the places in the file that may create a resource are not read.", new SourceLocation($file, $exception->sourceLine));

            return;
        }

        foreach ($this->creations->in($context->classes, $statements, $names) as $creation) {
            $links->created($creation->resource, $creation->model, new SourceLocation($file, $creation->line), $creation->shaped);
        }
    }

    /**
     * @param bool $wraps whether the resource wraps what it is created with, so that the
     *                    places that create it were read
     */
    private function addResource(ClassInfo $resource, bool $wraps, ResourceLinks $links, AnalysisContext $context, DiagnosticScope $diagnostics): void
    {
        $resourceId = NodeId::resource($resource->name);
        $unread = $links->unread($resource->name);
        $shaped = $links->shaped($resource->name);
        // The methods the resource has of those Laravel runs on it, `toArray()` first; none
        // when it takes them all from Laravel.
        $methods = $context->classes->availableMethods($resource->name, $this->handlers->forResource($resource->name, $context->classes));
        $context->graph->addNode(new Node(
            $resourceId,
            NodeKind::Resource,
            $resource->name,
            [
                'unread_creations' => $unread,
                'shaped_creation' => $shaped === null ? null : (string) $shaped,
                'class' => $resource->name,
                'method' => $methods[0] ?? null,
                'methods' => $methods,
                'in_project' => true,
            ],
            $resource->location,
        ));
        $wrapped = $links->of($resource->name);

        foreach ($wrapped as $model => $link) {
            $context->graph->addEdge(new Edge($resourceId, NodeId::model($model), EdgeKind::Wraps, $link->confidence, $link->location));
        }

        if ($wrapped === []) {
            $created = match (true) {
                ! $wraps => 'its constructor wraps something other than what it is given, or does so in a way Nexus does not follow.',
                $unread === 0 => 'the project creates it nowhere Nexus reads.',
                $unread === 1 => 'the one place that creates it passes neither a query that starts at a model nor a variable or parameter that holds one.',
                default => "none of the {$unread} places that create it passes a query that starts at a model, or a variable or parameter that holds one.",
            };
            $diagnostics->notice(
                "Nexus finds no model {$resource->name} wraps: neither #[UseResource], a @mixin tag nor Laravel's naming rule ties it to one, and {$created}",
                $resource->location,
            );
        }
    }
}
