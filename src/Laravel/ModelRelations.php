<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\ClassIndex;
use Nexus\Php\FrameworkProperties;
use Override;

/**
 * Reads the relations of models as Eloquent defines them: a method of the model, of a trait it
 * uses or of a parent, whose code is one return statement that starts with a call of one of
 * Eloquent's relation methods on the model, such as `return $this->hasMany(Comment::class);`,
 * whatever calls follow on its result. `self` and `static` stand for the model. A relation
 * whose model is named at runtime, or that gives a model of any class, as `morphTo()` does, is
 * not read.
 */
final readonly class ModelRelations implements FrameworkProperties
{
    /**
     * The relation methods of a model that give one model, lowercase.
     */
    private const array TO_ONE = ['belongsto', 'hasone', 'morphone', 'hasonethrough'];

    /**
     * The relation methods of a model that give a collection of models, lowercase.
     */
    private const array TO_MANY = ['hasmany', 'belongstomany', 'morphmany', 'morphtomany', 'morphedbymany', 'hasmanythrough'];

    /**
     * The names a relation gives the model it is defined on by, lowercase.
     */
    private const array OWN_CLASS = ['self', 'static'];

    /**
     * @param Eloquent $eloquent tells which classes are models
     */
    public function __construct(
        private Eloquent $eloquent,
    ) {}

    /**
     * @param string $method the method, named without regard to case, as PHP finds it in the
     *                       lineage of the model
     *
     * @return ModelRelation|null the relation the method defines; null for a method that
     *                            defines none Nexus reads, or a class that is no model of the
     *                            project
     */
    public function of(ClassIndex $classes, string $model, string $method): ?ModelRelation
    {
        $class = $classes->find($model);
        $composed = $class !== null && $this->eloquent->isModel($classes, $class) ? $classes->composedMethod($class->name, $method) : null;
        $call = $composed === null ? null : $composed->part->returnedCalls[strtolower($composed->name)] ?? null;
        $kind = strtolower($call->method ?? '');

        if ($class === null || $call?->class === null || ! in_array($kind, [...self::TO_ONE, ...self::TO_MANY], true)) {
            return null;
        }

        $related = in_array(strtolower($call->class), self::OWN_CLASS, true) ? $class->name : $classes->find($call->class)->name ?? $call->class;

        return new ModelRelation($related, in_array($kind, self::TO_ONE, true));
    }

    /**
     * The model a relation of the model to one model gives for the property named after it,
     * as Eloquent loads it when the model has no attribute of that name.
     */
    #[Override]
    public function propertyTypes(ClassIndex $classes, string $class, string $property): array
    {
        $relation = $this->of($classes, $class, $property);

        return $relation !== null && $relation->one ? [$relation->related] : [];
    }
}
