<?php

declare(strict_types=1);

namespace Nexus\Impact;

use Nexus\Graph\SourceLocation;

/**
 * A change placed in a project class.
 */
final readonly class CodeChange
{
    /**
     * @param string|null $method the method that changed, for a change in a method
     * @param SourceLocation $location the first changed line, or the declaration when no
     *                                 changed line is in it, such as a parent changed by an
     *                                 import
     */
    private function __construct(
        public string $class,
        public ?string $method,
        public ChangeScope $scope,
        public SourceLocation $location,
    ) {}

    /**
     * A method added or changed, which reaches whatever runs it.
     */
    public static function inMethod(string $class, string $method, SourceLocation $location): self
    {
        return new self($class, $method, ChangeScope::Method, $location);
    }

    /**
     * A change outside the methods of the class, such as a property, a constant, the
     * constructor or the declaration; it reaches every method run on the class or a subclass.
     */
    public static function inBody(string $class, SourceLocation $location): self
    {
        return new self($class, null, ChangeScope::Body, $location);
    }

    /**
     * @return string how the change appears at the start of an impact path
     */
    public function id(): string
    {
        return 'code:' . $this->class . ($this->method === null ? '' : "::{$this->method}");
    }

    /**
     * @return string the same for the changes of one method, and for the changes of one class
     *                outside its methods
     */
    public function key(): string
    {
        return strtolower("{$this->class}::{$this->method}");
    }
}
