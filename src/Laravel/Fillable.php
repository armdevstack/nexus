<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Diagnostics\Doubt;
use Nexus\Graph\SourceLocation;
use Nexus\Php\Ast;
use Nexus\Php\ClassAttribute;
use Nexus\Php\ClassIndex;
use Nexus\Php\ClassInfo;
use Nexus\Php\ClassSource;
use Nexus\Php\KnownValues;
use Nexus\Project\Project;
use PhpParser\Node;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Unset_;
use PhpParser\NodeFinder;

/**
 * Reads the attributes a model lets fill() set, as GuardsAttributes keeps them: the
 * `$fillable` property, the `#[Fillable]` attribute and what mergeFillable() adds, read from
 * the source without running it.
 */
final readonly class Fillable
{
    private const string ATTRIBUTE = 'Illuminate\Database\Eloquent\Attributes\Fillable';

    /**
     * @param ClassSource $source reads the declarations of the model, its traits and parents
     * @param PropertyAttributes $properties reads the attributes `$fillable` and the arrays
     *                                       passed to mergeFillable() list
     */
    public function __construct(
        private ClassSource $source,
        private PropertyAttributes $properties,
    ) {}

    /**
     * The fillable attributes of the model: the `$fillable` of the nearest class of the
     * lineage that declares it, in its body or a trait, then those of the nearest
     * `#[Fillable]` attribute, then those the mergeFillable() calls in the methods of the model, its traits and parents may add. Whatever the source does
     * not spell out is a doubt: an entry that is not a string Nexus can read, a fillable()
     * call, which replaces the attributes, or a write to the property.
     */
    public function of(Project $project, ClassIndex $classes, string $model): NamedAttributes
    {
        $fillable = $this->properties->declared($project, $classes, $model, AttributeProperty::Fillable)
            ->followedBy($this->attribute($project, $classes, $model));

        foreach ($classes->parts($model) as $part) {
            $fillable = $fillable->followedBy($this->changesIn($project, $part, $model));
        }

        return $fillable;
    }

    /**
     * The attributes of the `#[Fillable]` Eloquent finds first, as resolveClassAttribute()
     * looks: on the model, on the traits it uses, then on each parent the same way. It takes
     * strings, or one array of strings.
     */
    private function attribute(Project $project, ClassIndex $classes, string $model): NamedAttributes
    {
        foreach ($classes->lineage($model) as $class) {
            foreach ([$class, ...array_filter(array_map($classes->trait(...), $class->traits))] as $part) {
                $attribute = $part->attribute(self::ATTRIBUTE);

                if ($attribute !== null) {
                    return $this->attributeNames($project, $part, $attribute);
                }
            }
        }

        return new NamedAttributes();
    }

    private function attributeNames(Project $project, ClassInfo $part, ClassAttribute $attribute): NamedAttributes
    {
        $location = new SourceLocation($part->location->file, $attribute->line);
        $declaration = $this->source->declaration($project, $part);
        $arguments = $attribute->positional();
        $values = $declaration === null ? null : KnownValues::in($declaration);
        $first = $values?->resolve($arguments[0] ?? null);
        // Eloquent takes the first argument for the whole list when it is an array.
        $columns = $first instanceof Array_ ? $first : new Array_(array_map(static fn(Expr $argument): ArrayItem => new ArrayItem($argument, attributes: $argument->getAttributes()), $arguments));
        $names = $values === null || $arguments === [] ? null : $this->properties->listed($columns, $values, AttributeProperty::Fillable, $part, $location);

        return $names ?? $this->doubt("Cannot read the #[Fillable] attribute of {$part->name}: Nexus reads strings, or an array of strings.", $location);
    }

    private function changesIn(Project $project, ClassInfo $part, string $model): NamedAttributes
    {
        $declaration = $this->source->declaration($project, $part);

        if ($declaration === null) {
            return $this->doubt("Cannot read the methods of {$part->name}, which may change the fillable attributes.", $part->location);
        }

        $fillable = new NamedAttributes();

        foreach ($declaration->getMethods() as $method) {
            foreach (new NodeFinder()->find($method->stmts ?? [], $this->changesFillable(...)) as $change) {
                $fillable = $fillable->followedBy($this->change($change, KnownValues::runningFor($declaration, $part, $model), $part, $method));
            }
        }

        return $fillable;
    }

    /**
     * Whether the node calls mergeFillable() or fillable(), or writes or unsets the `fillable`
     * property of an object or an element of it.
     */
    private function changesFillable(Node $node): bool
    {
        if ($node instanceof MethodCall) {
            return in_array(strtolower(Ast::methodName($node) ?? ''), ['mergefillable', 'fillable'], true);
        }

        $targets = match (true) {
            $node instanceof Assign, $node instanceof AssignOp, $node instanceof AssignRef => [$node->var],
            $node instanceof Unset_ => $node->vars,
            default => [],
        };

        return array_any($targets, $this->isFillableProperty(...));
    }

    private function isFillableProperty(Expr $target): bool
    {
        while ($target instanceof ArrayDimFetch) {
            $target = $target->var;
        }

        return $target instanceof PropertyFetch && $target->name instanceof Identifier && $target->name->toString() === 'fillable';
    }

    private function change(Node $change, KnownValues $values, ClassInfo $part, ClassMethod $method): NamedAttributes
    {
        $location = new SourceLocation($part->location->file, $change->getStartLine());
        $where = "{$part->name}::{$method->name}()";

        if (! $change instanceof MethodCall) {
            return new NamedAttributes(doubt: new Doubt("{$where} writes the fillable property of a model, which Nexus does not follow.", $location), mayRemove: true);
        }

        if (strcasecmp(Ast::methodName($change) ?? '', 'fillable') === 0) {
            return new NamedAttributes(doubt: new Doubt("{$where} replaces the fillable attributes of a model, which Nexus does not follow.", $location), mayRemove: true);
        }

        $property = AttributeProperty::Fillable;
        $names = $this->properties->listed(Ast::argument($change, 0, 'fillable'), $values, $property, $part, $location);

        return $names ?? $this->doubt("Cannot read the attributes {$where} merges into the fillable ones: Nexus reads {$property->form()}.", $location);
    }

    private function doubt(string $doubt, SourceLocation $evidence): NamedAttributes
    {
        return new NamedAttributes(doubt: new Doubt($doubt, $evidence));
    }
}
