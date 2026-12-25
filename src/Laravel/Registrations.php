<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\ClassAttribute;
use Nexus\Php\ClassIndex;
use Nexus\Php\ClassInfo;
use Nexus\Php\ClassSource;
use Nexus\Project\Project;
use PhpParser\Node\Name;

/**
 * Tells whether a change in a class may change what the project registers with Laravel, which
 * the changed code alone does not show and Nexus does not follow: anything in a service
 * provider or a trait one uses, which Laravel runs as it boots; the accessor of a facade,
 * which names what its static calls go to; the `subscribe()` of an event subscriber, which
 * maps its listeners to events; and the body of a class or an interface whose attributes bind
 * it in the service container.
 */
final readonly class Registrations
{
    private const string SERVICE_PROVIDER = 'illuminate\support\serviceprovider';

    private const string FACADE = 'illuminate\support\facades\facade';

    private const string ACCESSOR = 'getfacadeaccessor';

    private const string SUBSCRIBE = 'subscribe';

    /**
     * The types of the dispatcher a subscriber's `subscribe()` is given, lowercase.
     */
    private const array DISPATCHERS = ['illuminate\contracts\events\dispatcher', 'illuminate\events\dispatcher'];

    /**
     * The attributes through which the service container binds a class or an interface, or
     * keeps what it builds, lowercase.
     */
    private const array CONTAINER_ATTRIBUTES = [
        'illuminate\container\attributes\bind',
        'illuminate\container\attributes\bindwhen',
        'illuminate\container\attributes\singleton',
        'illuminate\container\attributes\scoped',
    ];

    /**
     * @param ClassSource $source reads the `subscribe()` of a class
     */
    public function __construct(
        private ClassSource $source,
    ) {}

    /**
     * @param string $class a class, trait or interface of the project
     * @param string|null $method the method that changed; null for a change in the body
     */
    public function changedBy(string $class, ?string $method, ClassIndex $classes, Project $project): bool
    {
        $declaration = $classes->declaration($class);
        $method = $method === null ? null : strtolower($method);

        return $declaration !== null && match ($method) {
            null => $this->isProviderPart($declaration, $classes) || $this->isBound($declaration),
            self::ACCESSOR => $this->isProviderPart($declaration, $classes) || $this->extends($declaration->name, self::FACADE, $classes),
            self::SUBSCRIBE => $this->isProviderPart($declaration, $classes) || $this->subscribes($declaration, $project),
            default => $this->isProviderPart($declaration, $classes),
        };
    }

    /**
     * Whether the declaration is a service provider, or a trait one of the project uses.
     */
    private function isProviderPart(ClassInfo $declaration, ClassIndex $classes): bool
    {
        if (! $declaration->isTrait) {
            return $this->extends($declaration->name, self::SERVICE_PROVIDER, $classes);
        }

        $key = strtolower($declaration->name);

        return array_any($classes->all(), fn(ClassInfo $class): bool => $this->extends($class->name, self::SERVICE_PROVIDER, $classes)
            && array_any($classes->parts($class->name), static fn(ClassInfo $part): bool => strtolower($part->name) === $key));
    }

    private function extends(string $class, string $ancestor, ClassIndex $classes): bool
    {
        return in_array($ancestor, array_map(strtolower(...), $classes->ancestors($class)), true);
    }

    /**
     * Whether the class or the interface carries an attribute of the service container.
     */
    private function isBound(ClassInfo $declaration): bool
    {
        return array_any($declaration->attributes, static fn(ClassAttribute $attribute): bool => in_array(strtolower(ltrim($attribute->name, '\\')), self::CONTAINER_ATTRIBUTES, true));
    }

    /**
     * Whether the `subscribe()` of the class takes the dispatcher, as that of a subscriber
     * does: its first parameter typed as the dispatcher, or not typed.
     */
    private function subscribes(ClassInfo $declaration, Project $project): bool
    {
        $method = $this->source->method($project, $declaration, self::SUBSCRIBE);
        $type = $method?->params[0]->type ?? null;

        return $method !== null && $method->params !== [] && ($type === null || ($type instanceof Name && in_array($type->toLowerString(), self::DISPATCHERS, true)));
    }
}
