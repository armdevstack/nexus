<?php

declare(strict_types=1);

namespace Nexus\Php;

/**
 * The code of a project class or enum, the traits it uses and its project parents: where PHP
 * finds a method, which method a call on the same object runs, and the declared type of a
 * property.
 */
final readonly class ClassCode
{
    /**
     * @param string $class the class or enum, as the caller names it
     * @param ClassIndex $index tells which declaration PHP runs for a method of the class
     * @param array<string, DeclaredClass> $declared the code of each class and trait of the
     *                                               lineage, by lowercase name, nearest level
     *                                               first and each level as PHP composes it;
     *                                               one whose file no longer parses is missing
     */
    public function __construct(
        private string $class,
        private ClassIndex $index,
        private array $declared,
        private FrameworkProperties $framework,
    ) {}

    /**
     * The method PHP runs under the name, as {@see ClassIndex::composedMethod()} finds it, run
     * for this class.
     *
     * @param int $from the lineage position to start the search at: 0 for the class itself
     */
    public function method(string $name, int $from = 0): ?ReachedMethod
    {
        $composed = $this->index->composedMethod($this->class, $name, $from);

        if ($composed === null) {
            return null;
        }

        $method = $this->declared[strtolower($composed->part->name)]->methods[strtolower($composed->name)] ?? null;

        return $method?->hasBody === true ? new ReachedMethod($this->class, $method, 0, $composed->depth) : null;
    }

    /**
     * The closures the method, run for this class, hands the framework to keep under the name,
     * with those of each method it calls on the same class or object in turn, as `boot()`
     * calls `parent::boot()`; each runs for the class its method runs for, at its level.
     *
     * @return list<ReachedMethod> each closure once, in the order of the code
     */
    public function keptClosures(string $method, string $name): array
    {
        $pending = array_filter([$this->method($method)]);
        $visited = [];
        $closures = [];

        while (($current = array_shift($pending)) !== null) {
            if (isset($visited[$current->key()])) {
                continue;
            }

            $visited[$current->key()] = true;
            array_push($closures, ...array_map(fn(MethodCode $closure): ReachedMethod => new ReachedMethod($current->class, $closure, 0, $current->depth), $current->method->kept[$name] ?? []));
            array_push($pending, ...array_filter(array_map(fn(CallSite $call): ?ReachedMethod => $this->calledOnSameObject($call, $current), $current->method->calls)));
        }

        return $closures;
    }

    /**
     * The method a call through `$this`, `self`, `static` or `parent` runs, or one that names
     * the class or a parent, such as `Invoice::total()` inside Invoice. PHP passes the class
     * `static` stands for on through `$this`, `self`, `static` and `parent`; a call that names
     * a class instead runs a static method for that class, such as `Document::stamp()` for
     * Document.
     *
     * @param ReachedMethod $caller the method the call is made in, reached for this class: the
     *                              level it was found at is where `self` and `parent` start
     *
     * @return ReachedMethod|null null for a call on another object or to a method the project
     *                            lineage does not declare
     */
    public function calledOnSameObject(CallSite $call, ReachedMethod $caller): ?ReachedMethod
    {
        if ($call->isOnSameObject()) {
            return $this->method($call->method, match (strtolower($call->target)) {
                'self' => $caller->depth,
                'parent' => $caller->depth + 1,
                default => 0,
            });
        }

        $named = $this->depthOfNamed($call);
        $called = $named === null ? null : $this->method($call->method, $named);

        if ($named === null || $called === null || ! $called->method->isStatic) {
            return $called;
        }

        return new ReachedMethod($this->index->lineage($this->class)[$named]->name, $called->method, 0, $called->depth - $named);
    }

    /**
     * The types of the object the property holds: the classes its declared type allows, or,
     * for a property the class does not declare, the very classes of the object the framework
     * gives for it, such as the model a relation of a model loads, as
     * {@see FrameworkProperties} tells them.
     */
    public function propertyTypes(string $property): ObjectTypes
    {
        foreach ($this->declared as $part) {
            if (isset($part->propertyTypes[$property])) {
                return ObjectTypes::declaredAs($part->propertyTypes[$property]);
            }
        }

        return ObjectTypes::exactly($this->framework->propertyTypes($this->index, $this->class, $property));
    }

    /**
     * @return int|null where the class a static call names stands in the lineage
     */
    private function depthOfNamed(CallSite $call): ?int
    {
        if (! $call->isStatic) {
            return null;
        }

        return array_find_key($this->index->lineage($this->class), static fn(ClassInfo $class): bool => strcasecmp($class->name, ltrim($call->target, '\\')) === 0);
    }
}
