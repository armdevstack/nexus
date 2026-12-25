<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Diagnostics\Doubt;
use Nexus\Php\ClassIndex;
use Nexus\Php\ClassInfo;

/**
 * Tells whether a model handles its attributes the way Nexus mirrors Eloquent's, for one
 * {@see AttributeAccess}: reading, writing, inserting defaults, stamping timestamps or
 * querying. It does when no class or trait of the project declares one of the methods the
 * attribute goes through that way, and each trait and parent from outside the project is
 * Laravel's own. Anything else may handle an attribute in a way Nexus does not follow, as
 * spatie/laravel-translatable does by overriding getAttributeValue() and setAttribute().
 */
final readonly class AttributeHandling
{
    /**
     * Where the traits and classes of Laravel and its own packages live, in lowercase: Nexus
     * trusts them to handle attributes as Eloquent does, since they add relations, methods and
     * casts, not another way to handle an attribute.
     */
    private const array LARAVEL_NAMESPACES = ['illuminate\\', 'laravel\\'];

    /**
     * Why the model may handle its attributes in a way Nexus does not follow, at the first
     * place that makes it so, the model's own class first; null when it handles them as
     * Eloquent does.
     */
    public function doubt(ClassIndex $classes, string $model, AttributeAccess $access): ?Doubt
    {
        $parts = $classes->parts($model);

        foreach ($parts as $part) {
            $doubt = $this->handlingMethod($part, $access) ?? $this->packageTrait($classes, $part, $access);

            if ($doubt !== null) {
                return $doubt;
            }
        }

        return $this->packageParent($classes, $model, $access);
    }

    /**
     * A method the attribute goes through that the part declares with a body, or that its
     * trait adaptations give from a trait.
     */
    private function handlingMethod(ClassInfo $part, AttributeAccess $access): ?Doubt
    {
        $method = array_find($access->methods(), static fn(string $method): bool => $part->implementsMethod($method) || $part->adapts($method));

        return $method === null ? null : new Doubt(
            "{$part->name}::{$method}() changes how the model {$access->value} its attributes, which Nexus does not follow.",
            $part->methodLocation($method) ?? $part->location,
        );
    }

    private function packageTrait(ClassIndex $classes, ClassInfo $part, AttributeAccess $access): ?Doubt
    {
        $trait = array_find($part->traits, fn(string $trait): bool => $classes->trait($trait) === null && ! $this->isLaravels($trait));

        return $trait === null ? null : new Doubt(
            "{$part->name} uses {$trait}, a trait outside the project that Nexus does not read, which may change how the model {$access->value} its attributes.",
            $part->location,
        );
    }

    /**
     * The first parent outside the project, the last of the ancestors, when it is not
     * Laravel's own, such as the Model of a MongoDB package.
     */
    private function packageParent(ClassIndex $classes, string $model, AttributeAccess $access): ?Doubt
    {
        $ancestors = $classes->ancestors($model);
        $outside = $ancestors === [] ? null : $ancestors[array_key_last($ancestors)];
        $lineage = $classes->lineage($model);
        $child = $lineage === [] ? null : $lineage[array_key_last($lineage)];

        if ($outside === null || $child === null || $classes->find($outside) !== null || $this->isLaravels($outside)) {
            return null;
        }

        return new Doubt(
            "{$child->name} extends {$outside}, a class outside the project that Nexus does not read, which may change how the model {$access->value} its attributes.",
            $child->location,
        );
    }

    private function isLaravels(string $name): bool
    {
        $name = strtolower(ltrim($name, '\\'));

        return array_any(self::LARAVEL_NAMESPACES, static fn(string $namespace): bool => str_starts_with($name, $namespace));
    }
}
