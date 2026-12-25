<?php

declare(strict_types=1);

namespace Nexus\Php;

/**
 * A call of a method the project does not declare, made on a class of the project, on an
 * object of it or on a query of its objects: a method the framework gives the class, such as
 * `save()` of a model.
 */
final readonly class FrameworkCall
{
    /**
     * @param string $class the class of the project the call is made on
     * @param string $method the method called, as the code writes it
     * @param CalledOn $on what of the class the call is made on
     * @param int|null $line the line of the call in the method that makes it, when known
     */
    public function __construct(
        public string $class,
        public string $method,
        public CalledOn $on,
        public ?int $line = null,
    ) {}
}
