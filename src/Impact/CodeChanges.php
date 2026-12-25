<?php

declare(strict_types=1);

namespace Nexus\Impact;

use Closure;
use Nexus\Php\ClassIndex;
use Nexus\Php\ReachedMethod;

/**
 * The code changes of a change set, found by method and by class.
 */
final readonly class CodeChanges
{
    /**
     * @var array<string, CodeChange> by the key of the method
     */
    private array $methods;

    /**
     * @var array<string, CodeChange> by lowercase class name
     */
    private array $bodies;

    /**
     * @var array<string, list<CodeChange>> by lowercase class name
     */
    private array $classes;

    /**
     * @param list<CodeChange> $changes the code changes of the change set, one per method or
     *                                  class body
     */
    public function __construct(
        public array $changes,
    ) {
        $methods = [];
        $bodies = [];
        $classes = [];

        foreach ($changes as $change) {
            if ($change->scope === ChangeScope::Method) {
                $methods[$change->key()] = $change;
            } else {
                $bodies[strtolower($change->class)] = $change;
            }

            $classes[strtolower($change->class)][] = $change;
        }

        $this->methods = $methods;
        $this->bodies = $bodies;
        $this->classes = $classes;
    }

    /**
     * Whether no project class changed, in its methods or outside them.
     */
    public function isEmpty(): bool
    {
        return $this->changes === [];
    }

    /**
     * @param string $key the declaring class and the method, lowercase, as {@see \Nexus\Php\MethodCode::key()} gives it
     */
    public function method(string $key): ?CodeChange
    {
        return $this->methods[$key] ?? null;
    }

    /**
     * The change in the class outside its methods, if any, with the class name matched in any
     * case.
     */
    public function body(string $class): ?CodeChange
    {
        return $this->bodies[strtolower($class)] ?? null;
    }

    /**
     * @return list<CodeChange> the changes in the body and the methods of the class
     */
    public function inClass(string $class): array
    {
        return $this->classes[strtolower($class)] ?? [];
    }

    /**
     * @param Closure(string): bool $counts whether the changes of a class the code names count,
     *                                      by its name as the project declares it
     *
     * @return list<CodeChange> the changed bodies of the class the method runs on and of the
     *                          classes, enums and interfaces its code names that count, with
     *                          the declarations of the project they take members from, each
     *                          once
     */
    public function bodiesRunBy(ReachedMethod $reached, ClassIndex $classes, Closure $counts): array
    {
        if ($this->bodies === []) {
            return [];
        }

        $named = array_filter(
            array_map(static fn(string $name): ?string => $classes->declaration($name)?->name, array_keys($reached->method->names)),
            static fn(?string $class): bool => $class !== null && $counts($class),
        );
        $bodies = [];

        foreach ([$reached->class, ...$named] as $name) {
            foreach ($classes->declarationsOf($name) as $class) {
                $body = $this->body($class->name);

                if ($body !== null) {
                    $bodies[$body->key()] = $body;
                }
            }
        }

        return array_values($bodies);
    }

    /**
     * The changes code runs that no edge of the graph takes anywhere, as a view does as it
     * renders: a changed method it reaches, and the changed body of a class it runs on or
     * names, a model among them.
     *
     * @param list<ReachedMethod> $reached the methods the code runs and those they reach
     *
     * @return list<CodeChange> each once, in the order the methods are reached
     */
    public function runBy(array $reached, ClassIndex $classes): array
    {
        $changes = [];

        foreach ($reached as $one) {
            $run = [$this->method($one->method->key()), ...$this->bodiesRunBy($one, $classes, static fn(string $class): bool => true)];

            foreach (array_filter($run, static fn(?CodeChange $change): bool => $change !== null) as $change) {
                $changes[$change->key()] = $change;
            }
        }

        return array_values($changes);
    }
}
