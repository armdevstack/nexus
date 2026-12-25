<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Diagnostics\Doubt;
use Nexus\Graph\SourceLocation;
use Nexus\Php\CallGraph;
use Nexus\Php\CallSite;
use Nexus\Php\ClassIndex;
use Nexus\Php\ClassInfo;
use Nexus\Php\ReachedMethod;

/**
 * Tells whether the rows a query of a model gives may hold columns other than those of its
 * table, so that a model it loads may have an attribute its table has no column for. Eloquent
 * selects the columns of the table alone, unless a builder of the model's own, from
 * #[UseEloquentBuilder] or `$builder`, or a global scope, from #[ScopedBy] or addGlobalScope()
 * in a method Laravel runs as it boots the model, joins another table, as BookStack's entities
 * join their container data. Other ways a model changes how it queries are
 * {@see AttributeHandling}'s to tell, for {@see AttributeAccess::Query}.
 */
final readonly class QueryColumns
{
    private const string BUILDER_ATTRIBUTE = 'Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder';

    private const string SCOPE_ATTRIBUTE = 'Illuminate\Database\Eloquent\Attributes\ScopedBy';

    /**
     * The static methods of Model that add a global scope, lowercase.
     */
    private const array SCOPE_METHODS = ['addglobalscope', 'addglobalscopes'];

    /**
     * Why a model its query loads may have the attributes of other tables, at the first place
     * that makes it so, the model's own class first; null when the query selects the columns of
     * its table alone.
     *
     * @param CallGraph $calls the calls of the project, which tell what the boot methods call
     */
    public function doubt(ClassIndex $classes, CallGraph $calls, string $model): ?Doubt
    {
        foreach ($classes->parts($model) as $part) {
            $doubt = $this->builder($part) ?? $this->scopedBy($part);

            if ($doubt !== null) {
                return $doubt;
            }
        }

        return $this->addedScope($classes, $calls, $model);
    }

    /**
     * A builder of its own the part gives the model, which may join other tables.
     */
    private function builder(ClassInfo $part): ?Doubt
    {
        $attribute = $part->attribute(self::BUILDER_ATTRIBUTE);
        $property = $part->property('builder');
        $line = $attribute->line ?? $property?->line;

        return $line === null ? null : new Doubt(
            "{$part->name} gives its query a builder of its own, which may join other tables and give a model their columns; Nexus does not follow it.",
            new SourceLocation($part->location->file, $line),
        );
    }

    /**
     * Global scopes the part names in #[ScopedBy], which may join other tables.
     */
    private function scopedBy(ClassInfo $part): ?Doubt
    {
        $attribute = $part->attribute(self::SCOPE_ATTRIBUTE);

        return $attribute === null ? null : new Doubt(
            "{$part->name} adds global scopes to its query with #[ScopedBy], which may join other tables and give a model their columns; Nexus does not follow them.",
            new SourceLocation($part->location->file, $attribute->line),
        );
    }

    /**
     * A global scope a boot method of the model adds, itself or through a method it calls on
     * the model, which may join other tables.
     */
    private function addedScope(ClassIndex $classes, CallGraph $calls, string $model): ?Doubt
    {
        $reached = array_merge(...array_map(static fn(string $method): array => $calls->reach($model, $method, 0), ModelEvents::bootMethods($model, $classes)));
        $adding = array_find($reached, static fn(ReachedMethod $method): bool => array_any(
            $method->method->calls,
            static fn(CallSite $call): bool => in_array(strtolower($call->method), self::SCOPE_METHODS, true),
        ));

        return $adding === null ? null : new Doubt(
            "{$adding->method->owner->name}::{$adding->method->name}() adds a global scope to the query of {$model}, which may join other tables and give a model their columns; Nexus does not follow it.",
            $adding->method->owner->methodLocation($adding->method->name),
        );
    }
}
