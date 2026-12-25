<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Diagnostics\Doubt;
use Nexus\Php\BuiltArray;
use Nexus\Php\ClassIndex;
use Nexus\Php\ClassInfo;
use Nexus\Php\ClassSource;
use Nexus\Php\ComposedMethod;
use Nexus\Php\ReturnedArrays;
use Nexus\Project\Project;

/**
 * Reads the fields of the JSON an API resource gives from the arrays its `toArray()` returns,
 * as `JsonResource::resolve()` filters them: each field with the value the code gives it, and
 * whether the resource may leave it out. Where the source does not tell every field, the
 * object says why.
 */
final readonly class ResourceFields
{
    /**
     * The methods `JsonResource::resolve()` runs before `toArray()`, any of which may give the
     * array of the resource in its place.
     */
    private const array RESOLVING = ['resolve', 'resolveResourceData', 'toAttributes'];

    /**
     * The property `toAttributes()` gives as the array of a resource that has it, in place of
     * `toArray()`.
     */
    private const string ATTRIBUTES = 'attributes';

    private const string TO_ARRAY = 'toArray';

    /**
     * @param ClassSource $source reads the code of `toArray()`
     * @param ReturnedArrays $arrays reads how `toArray()` builds the arrays it returns
     * @param ResourceValues $values reads the fields of each array
     * @param ResourceAttributes $attributes tells the properties the resource reads from itself
     * @param ClassRoles $roles tells collections and JSON:API resources apart
     */
    public function __construct(
        private ClassSource $source,
        private ReturnedArrays $arrays,
        private ResourceValues $values,
        private ResourceAttributes $attributes,
        private ClassRoles $roles,
    ) {}

    /**
     * The JSON object the resource gives: the fields of each array its `toArray()` returns,
     * where a field some of them lack is optional. A resource collection, a JSON:API resource,
     * one that leaves `toArray()` to `JsonResource` or gives its array another way, and an
     * array Nexus cannot follow, are a doubt.
     */
    public function of(Project $project, ClassIndex $classes, string $resource): ObjectValue
    {
        $toArray = $classes->composedMethod($resource, self::TO_ARRAY);
        $doubt = $this->givenElsewhere($classes, $resource, $toArray);

        if ($doubt !== null || $toArray === null) {
            return new ObjectValue(doubt: $doubt);
        }

        $method = $this->source->method($project, $toArray->part, $toArray->name);
        $source = "{$toArray->part->name}::{$toArray->name}()";

        if ($method === null) {
            return new ObjectValue(doubt: new Doubt("Cannot read {$source}, which gives the JSON of the resource.", $toArray->location()));
        }

        $scope = new ResourceScope($project, $resource, $classes, $toArray->part->location->file, $this->attributes->ownProperties($classes, $resource), wrapped: $this->attributes->wrappedIn($method));
        $objects = array_map(fn(BuiltArray $built): ObjectValue => $this->built($built, $source, $scope), $this->arrays->of($method));

        if ($objects === []) {
            return new ObjectValue(doubt: new Doubt("{$source} returns no array Nexus can read.", $toArray->location()));
        }

        return array_reduce(array_slice($objects, 1), static fn(ObjectValue $all, ObjectValue $one): ObjectValue => $all->either($one), $objects[0]);
    }

    /**
     * @return Doubt|null why the JSON of the resource is not the array of its own `toArray()`,
     *                    or not one Nexus reads; null when it is
     */
    private function givenElsewhere(ClassIndex $classes, string $resource, ?ComposedMethod $toArray): ?Doubt
    {
        $class = $classes->find($resource);
        $resolving = array_find(self::RESOLVING, static fn(string $method): bool => $classes->composedMethod($resource, $method) !== null);
        $declaring = array_find($classes->parts($resource), static fn(ClassInfo $part): bool => $part->property(self::ATTRIBUTES) !== null);

        return match (true) {
            $class === null => new Doubt("Cannot read {$resource}, whose toArray() gives its JSON."),
            $this->roles->isResourceCollection($resource, $classes) => new Doubt("{$resource} is a collection of resources, whose JSON Nexus does not read.", $class->location),
            $this->roles->isJsonApiResource($resource, $classes) => new Doubt("{$resource} is a JSON:API resource, whose document Nexus does not read.", $class->location),
            $resolving !== null => new Doubt("{$resource} gives its array through {$resolving}() in place of toArray(), which Nexus does not follow.", $classes->composedMethod($resource, $resolving)?->location()),
            $declaring !== null => new Doubt("{$declaring->name} declares \$attributes, which toAttributes() gives as the array of the resource in place of toArray(); Nexus does not follow it.", $declaring->location),
            $toArray === null => new Doubt("{$resource} leaves toArray() to JsonResource, which gives the array of what it wraps; Nexus does not read it.", $class->location),
            default => null,
        };
    }

    /**
     * The object one array `toArray()` returns gives, its steps reading the variables set
     * before them, which may have other fields where Nexus stops following how the array is
     * built.
     */
    private function built(BuiltArray $built, string $source, ResourceScope $scope): ObjectValue
    {
        $doubt = $built->unread === null ? null : new Doubt("{$source} builds the array it returns in a way Nexus does not follow, so the JSON may have other fields.", $scope->location($built->unread));

        return $this->values->object($built->entries, $this->values->withVariables($built->variables, $scope))->withDoubt($doubt);
    }
}
