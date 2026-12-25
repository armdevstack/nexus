<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Graph\SourceLocation;
use Nexus\Php\ClassIndex;
use Nexus\Project\Project;

/**
 * Where the code of an API resource is read: the resource and the classes around it, the
 * file of the code, the properties the resource reads from itself, and the variables whose
 * values are known, such as one `toArray()` sets before it builds its array, or the parameter
 * of a closure Laravel passes a loaded relation, and those that hold what the resource wraps.
 */
final readonly class ResourceScope
{
    /**
     * @param string $resource the resource class, whose methods `$this->...()` calls
     * @param string $file the file of the code, relative to the project
     * @param list<string> $own the properties `$this->...` reads from the resource itself, as
     *                          {@see ResourceAttributes::ownProperties()} tells them
     * @param array<string, array{FieldValue, bool}> $variables variable => the value it holds,
     *                                                       and whether it may be missing
     * @param list<string> $wrapped the variables that hold what the resource wraps, as
     *                              {@see ResourceAttributes::wrappedIn()} tells them
     * @param list<string> $within the methods of the resource whose code this is inside,
     *                             lowercase, the one `toArray()` calls first
     */
    public function __construct(
        public Project $project,
        public string $resource,
        public ClassIndex $classes,
        public string $file,
        public array $own,
        private array $variables = [],
        public array $wrapped = [],
        private array $within = [],
    ) {}

    /**
     * The line of the file.
     */
    public function location(int $line): SourceLocation
    {
        return new SourceLocation($this->file, $line);
    }

    /**
     * The same scope, where the variable holds the value, which may be missing, as a
     * conditional method gives it when its condition fails.
     */
    public function with(string $variable, FieldValue $value, bool $missing = false): self
    {
        return new self($this->project, $this->resource, $this->classes, $this->file, $this->own, [...$this->variables, $variable => [$value, $missing]], $this->wrapped, $this->within);
    }

    /**
     * The scope of the body of a closure: only the variables it imports, or every one in an
     * arrow function, which captures them, but its parameters, which hide those of the name.
     *
     * @param list<string>|null $imported the variables a closure imports with `use`; null for
     *                                    an arrow function
     * @param list<string> $parameters
     */
    public function enclosed(?array $imported, array $parameters): self
    {
        $sees = static fn(string $variable): bool => ($imported === null || in_array($variable, $imported, true)) && ! in_array($variable, $parameters, true);

        return new self(
            $this->project,
            $this->resource,
            $this->classes,
            $this->file,
            $this->own,
            array_filter($this->variables, $sees, ARRAY_FILTER_USE_KEY),
            array_values(array_filter($this->wrapped, $sees)),
            $this->within,
        );
    }

    /**
     * The scope of the code of a method of the resource, which sees none of the variables of
     * the code that calls it.
     *
     * @param string $name the method, lowercase
     *
     * @return self|null null inside the method itself, which would be read without end
     */
    public function entering(string $name, ResourceMethod $method): ?self
    {
        return in_array($name, $this->within, true)
            ? null
            : new self($this->project, $this->resource, $this->classes, $method->file, $this->own, wrapped: $method->wrapped, within: [...$this->within, $name]);
    }

    /**
     * @return array{FieldValue, bool}|null the value the variable is known to hold, and
     *                                      whether it may be missing; null when it is not
     *                                      known
     */
    public function variable(string $name): ?array
    {
        return $this->variables[$name] ?? null;
    }

    /**
     * Whether the resource, its traits or its parents of the project declare the method, so
     * that a call of it on `$this` runs that code rather than Laravel's.
     */
    public function declares(string $method): bool
    {
        return $this->classes->composedMethod($this->resource, $method) !== null;
    }
}
