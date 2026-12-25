<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\Ast;
use Nexus\Php\ClassIndex;
use Nexus\Php\ClassInfo;
use Nexus\Php\ClassSource;
use Nexus\Project\Project;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Stmt\ClassMethod;

/**
 * Finds the mutator Eloquent calls when an attribute is set, the way
 * HasAttributes::setAttribute() looks for one: a `set{Name}Attribute()` method first, else a
 * method named after the attribute that makes an Attribute with a setter.
 */
final readonly class Mutators
{
    /**
     * @param Naming $naming the method names Eloquent derives from the attribute
     * @param ClassSource $source reads the code of the mutator
     * @param EloquentAttribute $attribute recognizes the Attribute a mutator method makes
     */
    public function __construct(
        private Naming $naming,
        private ClassSource $source,
        private EloquentAttribute $attribute,
    ) {}

    /**
     * The mutator of the attribute, declared in the model, a trait it uses or a parent of the
     * project; null when it has none, and Eloquent sets the value under the attribute's own
     * name, through its cast if it has one.
     *
     * @param string $attribute the attribute as Eloquent keys it, the column name for a column
     */
    public function find(Project $project, ClassIndex $classes, string $model, string $attribute): ?Mutator
    {
        $legacy = 'set' . $this->naming->studly($attribute) . 'Attribute';
        $part = $classes->adaptingPart($model, $legacy) ?? $classes->declaringPart($model, $legacy);

        if ($part !== null) {
            return new Mutator("{$part->name}::{$legacy}()", $part->methodLocation($legacy) ?? $part->location);
        }

        $name = $this->naming->camel($attribute);
        $adapting = $classes->adaptingPart($model, $name);

        if ($adapting !== null) {
            return $this->doubt($adapting, $name, "Nexus cannot tell which method PHP runs for the mutator {$name}(): the trait adaptations of {$adapting->name} decide it.");
        }

        $part = $classes->declaringPart($model, $name);
        $method = $part === null ? null : $this->source->method($project, $part, $name);

        return $part === null || $method === null || ! $this->attribute->isReturnedBy($method) ? null : $this->attributeMutator($part, $method);
    }

    /**
     * HasAttributes::hasAttributeSetMutator(): the Attribute the method makes has a setter,
     * given to Attribute::set(), or as the second argument of Attribute::make() or
     * `new Attribute()`; Attribute::get() makes one without.
     */
    private function attributeMutator(ClassInfo $part, ClassMethod $method): ?Mutator
    {
        $name = $method->name->toString();
        $attribute = $this->attribute->madeBy($method);

        if ($attribute === null) {
            return $this->doubt($part, $name, "Nexus cannot read whether {$part->name}::{$name}() sets the attribute: it reads the Attribute made in the only return statement of the method, at its end.");
        }

        $factory = $attribute instanceof StaticCall ? strtolower(Ast::methodName($attribute) ?? '') : 'make';
        $setter = match ($factory) {
            'set' => Ast::argument($attribute, 0, 'set'),
            'get' => null,
            default => Ast::argument($attribute, 1, 'set'),
        };

        return $setter === null || Ast::isNull($setter) ? null : new Mutator("{$part->name}::{$name}()", $part->methodLocation($name) ?? $part->location);
    }

    private function doubt(ClassInfo $part, string $name, string $doubt): Mutator
    {
        return new Mutator("{$part->name}::{$name}()", $part->methodLocation($name) ?? $part->location, $doubt);
    }
}
