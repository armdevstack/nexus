<?php

declare(strict_types=1);

namespace Nexus\Php;

/**
 * A method a call graph reached, with the class of the object it runs on.
 */
final readonly class ReachedMethod
{
    /**
     * @param string $class the class of the object the method runs on, or the class a static
     *                      method was called through by name: it decides what calls through
     *                      `$this` and `static` run
     * @param int $hops how many times the calls moved to another object to get here
     * @param int $depth the level of the class's lineage the method was found at, where
     *                   `self` and `parent` in its code start: a trait used by the class and
     *                   by its parent gives one method at two levels
     */
    public function __construct(
        public string $class,
        public MethodCode $method,
        public int $hops,
        public int $depth = 0,
    ) {}

    /**
     * Identifies the method by the code that runs, the class it runs for and the level it was
     * found at: one method reached for two classes, or at two levels of one, is reached twice,
     * since what `$this`, `self` and `parent` call in it may differ; a closure of the method is
     * told by the line it starts at.
     */
    public function key(): string
    {
        return strtolower($this->class) . '|' . $this->method->key() . '|' . $this->depth . ($this->method->closure === null ? '' : "|{$this->method->closure}");
    }

    /**
     * The method with its hops counted from the start of the reach rather than from its caller.
     *
     * @param int $hops how many hops the caller is from the start
     */
    public function after(int $hops): self
    {
        return new self($this->class, $this->method, $this->hops + $hops, $this->depth);
    }

    /**
     * The types of the object a variable of the method holds: the classes of the objects the
     * method creates or fetches for it, the very class the method runs for when it holds the
     * object the method runs for, and the types its parameters, its inline `@var` tags and
     * its requests to the container give it.
     */
    public function variableTypes(string $variable): ObjectTypes
    {
        $exact = array_map(fn(string $class): string => strtolower($class) === 'static' ? $this->class : $class, $this->method->exactTypes[$variable] ?? []);

        return new ObjectTypes($exact, $this->method->variableTypes[$variable] ?? []);
    }

    /**
     * The types of the object the method returns, as its declared return type names them:
     * `self` and `static` are the very class it runs on, as `return $this` makes them.
     */
    public function returnedTypes(): ObjectTypes
    {
        $self = array_filter($this->method->returnTypes, static fn(string $type): bool => in_array(strtolower($type), ['self', 'static'], true));

        return new ObjectTypes($self === [] ? [] : [$this->class], array_values(array_diff($this->method->returnTypes, $self)));
    }
}
