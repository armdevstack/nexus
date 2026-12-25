<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Closure;
use Nexus\Diagnostics\Doubt;
use Nexus\Graph\SourceLocation;
use Nexus\Php\Ast;
use Nexus\Php\ClassIndex;
use Nexus\Php\ClassInfo;
use Nexus\Php\ClassSource;
use Nexus\Php\KnownValues;
use Nexus\Project\Project;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Unset_;
use PhpParser\NodeFinder;

/**
 * Reads the casts of a model as Eloquent builds them: the `$casts` the model declares or
 * inherits, merged with what its casts() method returns, then the casts mergeCasts() calls in
 * its methods and traits may add. Code outside the project is not read.
 */
final readonly class Casts
{
    /**
     * The most arrays one reading may open, spreads and array_merge() included: far more than
     * real casts need, and an end to a constant that spreads itself.
     */
    private const int MAX_ARRAYS = 64;

    /**
     * @param ClassSource $source reads the declarations of the model, its traits and parents
     * @param CastValues $values turns the value of each entry into the cast Eloquent keeps
     */
    public function __construct(
        private ClassSource $source,
        private CastValues $values,
    ) {}

    /**
     * The casts of the model. Whatever the source does not spell out becomes a doubt: a
     * `$casts` that is not an array, a casts() method that does not end by returning one, a
     * mergeCasts() of something else, a write to `$this->casts`.
     */
    public function of(Project $project, ClassIndex $classes, string $model): ModelCasts
    {
        return $this->property($project, $classes, $model)
            ->followedBy($this->method($project, $classes, $model, $model))
            ->followedBy($this->runtime($project, $classes, $model));
    }

    /**
     * The `$casts` of the nearest class of the lineage that declares it, in its body or a
     * trait; Model's own is empty.
     */
    private function property(Project $project, ClassIndex $classes, string $model): ModelCasts
    {
        foreach ($classes->lineage($model) as $class) {
            foreach ($classes->composition($class) as $part) {
                $property = $part->property('casts');

                if ($property === null) {
                    continue;
                }

                $declaration = $this->source->declaration($project, $part);
                $read = $declaration === null ? null : $this->read(Ast::propertyDefault($declaration, 'casts'), KnownValues::in($declaration), $part, static fn(): ?ModelCasts => null);

                return $read ?? $this->doubt("Cannot read the \$casts of {$part->name}: Nexus reads an array.", new SourceLocation($part->location->file, $property->line));
            }
        }

        return new ModelCasts();
    }

    /**
     * What the casts() method of the nearest class of the lineage that declares it returns,
     * in its body or a trait; Model's own returns an empty array.
     *
     * @param string $class the class whose casts() is called: the model, or the parent that
     *                      parent::casts() names
     * @param string $model the model, which `static::` and `$this` name wherever it runs
     */
    private function method(Project $project, ClassIndex $classes, string $class, string $model): ModelCasts
    {
        $adapting = $classes->adaptingPart($class, 'casts');

        if ($adapting !== null) {
            return $this->doubt("Nexus cannot tell which casts() PHP runs: the trait adaptations of {$adapting->name} decide it.", $adapting->location);
        }

        foreach ($classes->lineage($class) as $owner) {
            foreach ($classes->composition($owner) as $part) {
                $location = $part->implementsMethod('casts') ? $part->methodLocation('casts') : null;

                if ($location === null) {
                    continue;
                }

                $declaration = $this->source->declaration($project, $part);
                $method = $declaration?->getMethod('casts');
                $returned = $method === null ? null : Ast::returnedAtEnd($method);
                $inherited = null;
                // Read once, however many times the method calls parent::casts().
                $parent = function () use (&$inherited, $project, $classes, $owner, $model): ModelCasts {
                    return $inherited ??= $owner->parent === null || $classes->find($owner->parent) === null
                        ? new ModelCasts()
                        : $this->method($project, $classes, $owner->parent, $model);
                };
                $read = $declaration === null || $returned === null ? null : $this->read($returned, KnownValues::runningFor($declaration, $part, $model), $part, $parent);

                return $read ?? $this->doubt(
                    "Cannot read what {$part->name}::casts() returns: Nexus reads a method whose only return, at its end, gives an array, parent::casts() or array_merge() of those.",
                    $location,
                );
            }
        }

        return new ModelCasts();
    }

    /**
     * The casts mergeCasts() calls in the methods of the model, its traits and parents may
     * add, whether or not the method runs.
     */
    private function runtime(Project $project, ClassIndex $classes, string $model): ModelCasts
    {
        $casts = new ModelCasts();

        foreach ($classes->parts($model) as $part) {
            $casts = $casts->followedBy($this->changesIn($project, $part, $model));
        }

        return $casts;
    }

    /**
     * The casts the methods of one class or trait may change.
     */
    private function changesIn(Project $project, ClassInfo $part, string $model): ModelCasts
    {
        $declaration = $this->source->declaration($project, $part);

        if ($declaration === null) {
            return $this->doubt("Cannot read the methods of {$part->name}, which may change the casts.", $part->location);
        }

        $casts = new ModelCasts();

        foreach ($declaration->getMethods() as $method) {
            foreach (new NodeFinder()->find($method->stmts ?? [], $this->changesCasts(...)) as $change) {
                $casts = $casts->followedBy($this->change($change, KnownValues::runningFor($declaration, $part, $model), $part, $method));
            }
        }

        return $casts;
    }

    /**
     * Whether the node calls mergeCasts(), or writes or unsets the `casts` property of an
     * object or an element of it: `$this->casts`, or `$post->casts` in a model event.
     */
    private function changesCasts(Node $node): bool
    {
        if ($node instanceof MethodCall) {
            return strcasecmp(Ast::methodName($node) ?? '', 'mergeCasts') === 0;
        }

        $targets = match (true) {
            $node instanceof Assign, $node instanceof AssignOp, $node instanceof AssignRef => [$node->var],
            $node instanceof Unset_ => $node->vars,
            default => [],
        };

        return array_any($targets, $this->isCastsProperty(...));
    }

    private function isCastsProperty(Expr $target): bool
    {
        while ($target instanceof ArrayDimFetch) {
            $target = $target->var;
        }

        return $target instanceof PropertyFetch && $target->name instanceof Identifier && $target->name->toString() === 'casts';
    }

    private function change(Node $change, KnownValues $values, ClassInfo $part, ClassMethod $method): ModelCasts
    {
        $location = new SourceLocation($part->location->file, $change->getStartLine());
        $where = "{$part->name}::{$method->name}()";

        if (! $change instanceof MethodCall) {
            return $this->doubt("{$where} writes the casts property of a model, which Nexus does not follow.", $location);
        }

        $read = $this->read(Ast::argument($change, 0, 'casts'), $values, $part, static fn(): ?ModelCasts => null);

        if ($read === null) {
            return $this->doubt("Cannot read the casts {$where} merges: Nexus reads an array.", $location);
        }

        return new ModelCasts(
            merged: array_map(static fn(string $cast): array => [$cast], $read->casts),
            unreadable: $read->unreadable,
            locations: $read->locations,
            declaredBy: $read->declaredBy,
        );
    }

    /**
     * @param Closure(): ?ModelCasts $parent what `parent::casts()` gives where the expression is
     *
     * @return ModelCasts|null the casts of an array, of `parent::casts()`, or of array_merge()
     *                         of those, spreads included; null for anything else, or an array
     *                         with a key the source does not spell out
     */
    private function read(?Expr $expression, KnownValues $values, ClassInfo $part, Closure $parent): ?ModelCasts
    {
        $arrays = self::MAX_ARRAYS;

        return $this->readWithin($expression, $values, $part, $parent, $arrays);
    }

    /**
     * @param Closure(): ?ModelCasts $parent
     * @param int $arrays how many more arrays the reading may open; none left reads as null
     */
    private function readWithin(?Expr $expression, KnownValues $values, ClassInfo $part, Closure $parent, int &$arrays): ?ModelCasts
    {
        if ($arrays-- <= 0) {
            return null;
        }

        if ($expression instanceof StaticCall && $this->isParentCasts($expression)) {
            return $parent();
        }

        if ($expression instanceof FuncCall && $expression->name instanceof Name && $expression->name->toLowerString() === 'array_merge') {
            return $this->joined($this->mergedArrays($expression), $values, $part, $parent, $arrays);
        }

        $array = $values->resolve($expression);

        if (! $array instanceof Array_) {
            return null;
        }

        $casts = new ModelCasts();

        foreach ($array->items as $item) {
            $read = $item->unpack ? $this->readWithin($item->value, $values, $part, $parent, $arrays) : $this->entry($item, $values, $part);

            if ($read === null) {
                return null;
            }

            $casts = $casts->followedBy($read);
        }

        return $casts;
    }

    /**
     * @return list<Expr|null> the arrays array_merge() joins, in order; null for a spread or
     *                         a placeholder, which Nexus cannot read
     */
    private function mergedArrays(FuncCall $call): array
    {
        $arrays = [];

        foreach ($call->getRawArgs() as $argument) {
            $arrays[] = $argument instanceof Arg && ! $argument->unpack ? $argument->value : null;
        }

        return $arrays;
    }

    /**
     * @param list<Expr|null> $expressions arrays joined in order; null for one Nexus cannot read
     * @param Closure(): ?ModelCasts $parent
     */
    private function joined(array $expressions, KnownValues $values, ClassInfo $part, Closure $parent, int &$arrays): ?ModelCasts
    {
        $casts = new ModelCasts();

        foreach ($expressions as $expression) {
            $read = $expression === null ? null : $this->readWithin($expression, $values, $part, $parent, $arrays);

            if ($read === null) {
                return null;
            }

            $casts = $casts->followedBy($read);
        }

        return $casts;
    }

    private function isParentCasts(StaticCall $call): bool
    {
        return $call->class instanceof Name && $call->class->toLowerString() === 'parent'
            && strcasecmp(Ast::methodName($call) ?? '', 'casts') === 0;
    }

    /**
     * @return ModelCasts|null the cast of one entry, or none for an integer key, which names no
     *                         attribute; null when the source does not spell out the key
     */
    private function entry(ArrayItem $item, KnownValues $values, ClassInfo $part): ?ModelCasts
    {
        if ($item->key === null || $item->key instanceof Int_) {
            return new ModelCasts();
        }

        $key = $values->string($item->key);

        if ($key === null) {
            return null;
        }

        $cast = $this->values->of($item->value, $values);
        $location = [$key => new SourceLocation($part->location->file, $item->getStartLine())];

        $declaredBy = [$key => $part->name];

        return $cast === null
            ? new ModelCasts(unreadable: $location, locations: $location, declaredBy: $declaredBy)
            : new ModelCasts([$key => $cast], locations: $location, declaredBy: $declaredBy);
    }

    private function doubt(string $doubt, SourceLocation $evidence): ModelCasts
    {
        return new ModelCasts(doubt: new Doubt($doubt, $evidence));
    }
}
