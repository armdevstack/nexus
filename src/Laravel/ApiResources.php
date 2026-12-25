<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Graph\SourceLocation;
use Nexus\Php\Ast;
use Nexus\Php\ClassAttribute;
use Nexus\Php\ClassIndex;
use Nexus\Php\ClassInfo;
use Nexus\Php\ClassSource;
use Nexus\Php\FunctionScope;
use Nexus\Php\Handover;
use Nexus\Php\HandoverKind;
use Nexus\Project\Project;
use PhpParser\Node;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;

/**
 * Knows Laravel's API resources: which classes are resources, which resource a model's
 * `toResource()` picks when it is given none, and what `toResourceCollection()` creates for a
 * collection of models.
 */
final readonly class ApiResources
{
    private const string USE_RESOURCE = 'Illuminate\Database\Eloquent\Attributes\UseResource';

    private const string USE_RESOURCE_COLLECTION = 'Illuminate\Database\Eloquent\Attributes\UseResourceCollection';

    /**
     * The method of a model that turns it into a resource, which a model may declare itself.
     */
    private const string TO_RESOURCE = 'toResource';

    /**
     * What Laravel adds to the name of a resource for the collection of it it looks for.
     */
    private const string COLLECTION = 'Collection';

    /**
     * @param ClassSource $source reads the constructors of a resource and its parents
     * @param ClassRoles $roles tells which classes Laravel turns into JSON as resources
     */
    public function __construct(
        private ClassSource $source,
        private ClassRoles $roles,
    ) {}

    /**
     * Whether the class is a concrete API resource: it extends JsonResource or
     * JsonApiResource, directly or through parents of the project, and is not a collection of
     * resources, which wraps resources rather than a model. An abstract base resource is not
     * one, since it is never created.
     */
    public function isResource(ClassIndex $classes, ClassInfo $class): bool
    {
        return $this->roles->isJsonResource($class->name, $classes) && ! $this->roles->isResourceCollection($class->name, $classes);
    }

    /**
     * The resource `toResource()` gives the model, as TransformsToResource::guessResource()
     * picks it: the class a `#[UseResource]` on the model itself names, else the first of the
     * names {@see self::guessedNames()} gives that is a resource of the project. Null when the
     * attribute names a class outside the project, which Laravel then uses as it is, or one
     * the source does not spell out, and when no class fits.
     */
    public function forModel(ClassIndex $classes, string $model): ?ModelResource
    {
        $class = $classes->find($model);
        $attribute = $class?->attribute(self::USE_RESOURCE);

        if ($class !== null && $attribute !== null) {
            $resource = $this->namedBy($attribute, $classes);

            return $resource !== null && $this->isResource($classes, $resource)
                ? new ModelResource($resource->name, true, new SourceLocation($class->location->file, $attribute->line))
                : null;
        }

        foreach ($this->guessedNames($model) as $name) {
            $resource = $classes->find($name);

            if ($resource !== null && $this->isResource($classes, $resource)) {
                return new ModelResource($resource->name, false, $resource->location);
            }
        }

        return null;
    }

    /**
     * The resource the model's `toResource()` creates when it is given none, as
     * TransformsToResource::guessResource() creates it, by its `make()`: the one
     * {@see forModel()} finds. Null when the model declares `toResource()` itself, or takes it
     * from a trait or a parent of the project, whose code runs instead, and when no resource
     * of the project fits.
     */
    public function toResource(ClassIndex $classes, string $model): ?Handover
    {
        $resource = $classes->composedMethod($model, self::TO_RESOURCE) === null ? $this->forModel($classes, $model) : null;

        return $resource === null ? null : new Handover($resource->resource, HandoverKind::Created);
    }

    /**
     * What `toResourceCollection()` of a collection of the model's objects creates when it is
     * given no resource, as TransformsToResourceCollection::guessResourceCollection() creates
     * it: the collection of resources a `#[UseResourceCollection]` on the model names, by
     * `new`; else the resource a `#[UseResource]` names, wrapped around each object by its
     * `collection()`; else the first collection of resources of the project named after one
     * of the names {@see guessedNames()} gives, with `Collection` added, by `new`; else the
     * resource {@see forModel()} finds, by its `collection()`. Null when an attribute names a
     * class outside the project, or one the source does not spell out, and when no class of
     * the project fits.
     */
    public function toResourceCollection(ClassIndex $classes, string $model): ?Handover
    {
        $class = $classes->find($model);
        $attribute = $class?->attribute(self::USE_RESOURCE_COLLECTION);

        if ($attribute !== null) {
            $collection = $this->namedBy($attribute, $classes);

            return $collection !== null && $this->roles->isResourceCollection($collection->name, $classes) ? new Handover($collection->name, HandoverKind::Created) : null;
        }

        $collection = $class?->attribute(self::USE_RESOURCE) === null ? $this->namedCollection($classes, $model) : null;

        if ($collection !== null) {
            return new Handover($collection, HandoverKind::Created);
        }

        $resource = $this->forModel($classes, $model);

        return $resource === null ? null : new Handover($resource->resource, HandoverKind::Collected);
    }

    /**
     * Whether the resource wraps what it is created with: JsonResource's own constructor does,
     * and so does each constructor of the resource and its parents of the project that passes
     * its first parameter on to `parent::__construct()` as it is. One that wraps something
     * else, such as `parent::__construct($post->latestRevision)`, does not, and neither does
     * one Nexus cannot read.
     */
    public function wrapsWhatItIsGiven(Project $project, ClassIndex $classes, string $resource): bool
    {
        foreach ($classes->lineage($resource) as $class) {
            $part = array_find($classes->composition($class), static fn(ClassInfo $part): bool => $part->implementsMethod('__construct'));
            $constructor = $part === null ? null : $this->source->method($project, $part, '__construct');

            if ($part !== null && ($constructor === null || ! $this->passesFirstParameter($constructor))) {
                return false;
            }
        }

        return true;
    }

    /**
     * TransformsToResource::guessResourceName(): for `App\Models\Blog\Post`, the classes
     * `App\Http\Resources\Blog\PostResource` and `App\Http\Resources\Blog\Post`; none for a
     * model outside a `Models` namespace.
     *
     * @return list<string>
     */
    public function guessedNames(string $model): array
    {
        $after = strpos($model, '\\Models\\');

        if ($after === false) {
            return [];
        }

        $base = substr($model, (int) strrpos($model, '\\') + 1);
        $relative = substr($model, $after + strlen('\\Models\\'));
        $namespace = str_contains($relative, '\\') ? substr($relative, 0, (int) strrpos($relative, '\\' . $base)) . '\\' : '';
        $resource = substr($model, 0, (int) strpos($model, '\\Models')) . "\\Http\\Resources\\{$namespace}{$base}";

        return ["{$resource}Resource", $resource];
    }

    /**
     * @return ClassInfo|null the class of the project the attribute names, by `::class` or a
     *                        string; null for one the source does not spell out, or outside
     *                        the project
     */
    private function namedBy(ClassAttribute $attribute, ClassIndex $classes): ?ClassInfo
    {
        $argument = $attribute->argument(0, 'class');
        $named = Ast::className($argument) ?? Ast::string($argument);

        return $named === null ? null : $classes->find($named);
    }

    /**
     * @return string|null the first collection of resources of the project named after one of
     *                     the names {@see guessedNames()} gives for the model, with
     *                     `Collection` added, such as `App\Http\Resources\PostCollection`
     */
    private function namedCollection(ClassIndex $classes, string $model): ?string
    {
        foreach ($this->guessedNames($model) as $name) {
            $collection = $classes->find($name . self::COLLECTION);

            if ($collection !== null && $this->roles->isResourceCollection($collection->name, $classes)) {
                return $collection->name;
            }
        }

        return null;
    }

    /**
     * Whether the constructor hands its first parameter, never given another value, to
     * `parent::__construct()` as its first argument.
     */
    private function passesFirstParameter(ClassMethod $constructor): bool
    {
        $first = $constructor->params[0]->var ?? null;
        $name = $first instanceof Variable && is_string($first->name) ? $first->name : null;

        if ($name === null || isset(FunctionScope::of($constructor)->values[$name])) {
            return false;
        }

        return new NodeFinder()->findFirst($constructor->stmts ?? [], static function (Node $node) use ($name): bool {
            $argument = $node instanceof StaticCall ? Ast::argument($node, 0, 'resource') : null;

            return $node instanceof StaticCall && $node->class instanceof Name && $node->class->toLowerString() === 'parent'
                && strcasecmp(Ast::methodName($node) ?? '', '__construct') === 0
                && $argument instanceof Variable && $argument->name === $name;
        }) !== null;
    }
}
