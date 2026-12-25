<?php

declare(strict_types=1);

namespace Nexus\Php;

/**
 * Tells the classes of the project an object may be when it is asked for by a type, as the
 * service container builds it: a listener named by an interface is each class that
 * implements it, or the class the container binds to it.
 */
interface BuildableClasses
{
    /**
     * @param string $type a class, an interface, an enum, or a name the service container binds
     *
     * @return list<string> the classes and enums of the project an object of the type can be;
     *                      none for a type outside the project that nothing binds
     */
    public function classesOf(string $type): array;
}
