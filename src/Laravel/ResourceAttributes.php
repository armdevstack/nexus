<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Diagnostics\Doubt;
use Nexus\Graph\SourceLocation;
use Nexus\Php\ClassIndex;
use Nexus\Php\ClassInfo;
use Nexus\Php\ClassSource;
use Nexus\Php\VariableWrites;
use Nexus\Project\Project;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PostDec;
use PhpParser\Node\Expr\PostInc;
use PhpParser\Node\Expr\PreDec;
use PhpParser\Node\Expr\PreInc;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;

/**
 * Reads the attributes an API resource takes from what it wraps, as DelegatesToResource
 * passes them on: `$this->title` and `$this['title']` read `title` of the resource's model,
 * and so do `$this->resource->title` and `$this->resource['title']`, also through a variable
 * a method sets to `$this->resource` and to nothing else.
 */
final readonly class ResourceAttributes
{
    /**
     * The properties JsonResource declares itself, which `$this->...` reads from the resource
     * rather than from what it wraps.
     */
    private const array OWN = ['resource', 'with', 'additional', 'wrap', 'forceWrapping'];

    /**
     * The methods through which a resource passes reads on to what it wraps; a resource that
     * declares one may read anything.
     */
    private const array DELEGATES = ['__get', '__isset', 'offsetGet', 'offsetExists'];

    /**
     * @param ClassSource $source reads the declarations of the resource, its traits and
     *                            parents
     * @param VariableWrites $writes tells what else a method sets a variable to
     */
    public function __construct(
        private ClassSource $source,
        private VariableWrites $writes,
    ) {}

    /**
     * The attributes the methods of the resource, its traits and its parents of the project
     * read from what it wraps, each at the first line that reads it; a property the resource
     * declares is its own. A part Nexus cannot read, and one that declares how reads are
     * passed on, are a doubt.
     */
    public function of(Project $project, ClassIndex $classes, string $resource): NamedAttributes
    {
        $parts = $classes->parts($resource);
        $declared = $this->ownProperties($classes, $resource);
        $attributes = new NamedAttributes();

        foreach ($parts as $part) {
            $attributes = $attributes->followedBy($this->readsOf($project, $part, $declared));
        }

        return $attributes;
    }

    /**
     * The properties `$this->...` reads from the resource itself rather than from what it
     * wraps: those of JsonResource, and those the resource, its traits and its parents of the
     * project declare.
     *
     * @return list<string>
     */
    public function ownProperties(ClassIndex $classes, string $resource): array
    {
        $parts = $classes->parts($resource);

        return [...self::OWN, ...array_merge(...array_map(static fn(ClassInfo $part): array => array_map(strval(...), array_keys($part->properties)), $parts))];
    }

    /**
     * The attribute of what the resource wraps the expression reads, as `$this->title` and
     * `$this['title']` read `title`, and `$this->resource->title` too.
     *
     * @param list<string> $declared the properties the resource reads from itself, as
     *                               {@see self::ownProperties()} tells them
     * @param list<string> $wrapped the variables that hold what the resource wraps, as
     *                              {@see self::wrappedIn()} tells them
     *
     * @return string|null the attribute; null when the expression reads none
     */
    public function read(Expr $expression, array $declared, array $wrapped = []): ?string
    {
        if (($expression instanceof PropertyFetch || $expression instanceof NullsafePropertyFetch) && $expression->name instanceof Identifier) {
            $name = $expression->name->toString();
            // `$this->title` reads the wrapped model, `$this->resource` and the other properties the resource itself.
            $own = in_array($name, $declared, true);

            return ($this->isThis($expression->var) && ! $own) || $this->isWrapped($expression->var, $wrapped) ? $name : null;
        }

        if ($expression instanceof ArrayDimFetch && $expression->dim instanceof String_) {
            return $this->isThis($expression->var) || $this->isWrapped($expression->var, $wrapped) ? $expression->dim->value : null;
        }

        return null;
    }

    /**
     * The variables the method sets to what the resource wraps, `$post = $this->resource`, and
     * to nothing else, so that a read through one reads it.
     *
     * @return list<string>
     */
    public function wrappedIn(ClassMethod $method): array
    {
        $code = $method->stmts ?? [];
        $names = [];

        foreach (new NodeFinder()->findInstanceOf($code, Assign::class) as $assign) {
            if ($assign->var instanceof Variable && is_string($assign->var->name) && $this->isWrapped($assign->expr)) {
                $names[$assign->var->name] = true;
            }
        }

        return array_values(array_filter(array_map(strval(...), array_keys($names)), fn(string $name): bool => $this->holdsWrapped($code, $name)));
    }

    /**
     * @param list<string> $declared the properties the resource reads from itself
     */
    private function readsOf(Project $project, ClassInfo $part, array $declared): NamedAttributes
    {
        $delegate = array_find(self::DELEGATES, $part->implementsMethod(...));

        if ($delegate !== null) {
            return new NamedAttributes(
                doubt: new Doubt("{$part->name}::{$delegate}() decides what the resource reads from what it wraps, which Nexus does not follow.", $part->methodLocation($delegate) ?? $part->location),
            );
        }

        $declaration = $this->source->declaration($project, $part);

        if ($declaration === null) {
            return new NamedAttributes(doubt: new Doubt("Cannot read {$part->name}, which may read attributes of what the resource wraps.", $part->location));
        }

        $names = [];

        foreach ($declaration->getMethods() as $method) {
            $names += $this->readsIn($method, $part, $declared);
        }

        return new NamedAttributes($names);
    }

    /**
     * @param list<string> $declared the properties the resource reads from itself
     *
     * @return array<string, NamedAttribute> the attributes the method reads from what the
     *                                       resource wraps, each at the first line that reads
     *                                       it
     */
    private function readsIn(ClassMethod $method, ClassInfo $part, array $declared): array
    {
        $finder = new NodeFinder();
        $wrapped = $this->wrappedIn($method);
        // A write such as `$this->cached = ...` is no read; it is told apart by identity, at once.
        $written = array_flip(array_map(static fn(Assign $assign): int => spl_object_id($assign->var), $finder->findInstanceOf($method, Assign::class)));
        $names = [];

        foreach ($finder->find($method, static fn(Node $node): bool => ! isset($written[spl_object_id($node)])) as $node) {
            $name = $node instanceof Expr ? $this->read($node, $declared, $wrapped) : null;

            if ($name !== null) {
                $names[$name] ??= new NamedAttribute($name, $part->name, new SourceLocation($part->location->file, $node->getStartLine()));
            }
        }

        return $names;
    }

    /**
     * Whether each write the code makes to the variable leaves it holding what the resource
     * wraps: it sets the variable to that, or sets a property or an element of the object,
     * which stays the same object.
     *
     * @param array<Node> $code
     */
    private function holdsWrapped(array $code, string $variable): bool
    {
        $writes = $this->writes->writing($code, $variable);

        return $writes !== null && array_all($writes, fn(Node $write): bool => self::changesMember($write) || ($write instanceof Assign && $this->isWrapped($write->expr)));
    }

    /**
     * Whether the write sets a property or an element of an object, `$post->status = ...`,
     * `$post['status'] = ...` or `$post->views++`, rather than the variable itself.
     */
    private static function changesMember(Node $write): bool
    {
        $target = $write instanceof Assign || $write instanceof AssignOp || $write instanceof PreInc || $write instanceof PreDec || $write instanceof PostInc || $write instanceof PostDec ? $write->var : null;

        return $target instanceof PropertyFetch || $target instanceof ArrayDimFetch;
    }

    /**
     * Whether the expression is `$this->resource`, what the resource wraps, or one of the
     * variables that hold it.
     *
     * @param list<string> $wrapped
     */
    private function isWrapped(Expr $expression, array $wrapped = []): bool
    {
        $isResource = ($expression instanceof PropertyFetch || $expression instanceof NullsafePropertyFetch)
            && $this->isThis($expression->var)
            && $expression->name instanceof Identifier && $expression->name->toString() === 'resource';

        return $isResource || ($expression instanceof Variable && in_array($expression->name, $wrapped, true));
    }

    private function isThis(Expr $expression): bool
    {
        return $expression instanceof Variable && $expression->name === 'this';
    }
}
