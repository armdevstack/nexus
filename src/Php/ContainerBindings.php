<?php

declare(strict_types=1);

namespace Nexus\Php;

/**
 * What the service container of the framework builds in one project: the classes bound to a
 * name, and the object each facade class stands for.
 */
interface ContainerBindings
{
    /**
     * @return list<string> the classes and names the container may build in place of the name,
     *                      through every binding and alias that leads from it; nothing for a
     *                      name nothing binds
     */
    public function boundTo(string $name): array;

    /**
     * @return string|null what the container is asked for when a static call is made on the
     *                     class, a facade; null for a class that is not one
     */
    public function facadeRoot(string $class): ?string;
}
