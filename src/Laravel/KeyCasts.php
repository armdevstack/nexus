<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Diagnostics\Doubt;
use Nexus\Graph\SourceLocation;
use Nexus\Php\Ast;
use Nexus\Php\ClassIndex;
use Nexus\Php\ClassInfo;
use Nexus\Php\ClassSource;
use Nexus\Php\KnownValues;
use Nexus\Project\Project;
use PhpParser\Node;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;

/**
 * Reads the cast getCasts() gives the key of a model, its key type when the model increments
 * the key, as Eloquent decides it: HasUuids and HasUlids, the `#[WithoutIncrementing]` and
 * `#[Table]` attributes, which initializeModelAttributes() reads, and the `$incrementing`
 * property, read from the source without running it.
 */
final readonly class KeyCasts
{
    private const string WITHOUT_INCREMENTING = 'Illuminate\Database\Eloquent\Attributes\WithoutIncrementing';

    private const string TABLE = 'Illuminate\Database\Eloquent\Attributes\Table';

    /**
     * The methods of Eloquent that tell whether the model increments its key, and its type,
     * in lower case.
     */
    private const array KEY_METHODS = ['getincrementing', 'getkeytype'];

    /**
     * @param ClassSource $source reads the declarations of the model, its traits and parents
     * @param Eloquent $eloquent tells the type of the key, and whether HasUuids or HasUlids
     *                           generate it
     */
    public function __construct(
        private ClassSource $source,
        private Eloquent $eloquent,
    ) {}

    /**
     * The cast of the key: none for a model without a key, or one that does not increment it.
     * A value the source does not spell out, and a method that decides it, are a doubt,
     * given with the type of the key.
     */
    public function of(Project $project, ClassIndex $classes, string $model): KeyCast
    {
        $parts = $classes->parts($model);
        $type = $this->eloquent->keyType($classes, $model);
        $unread = array_find($parts, fn(ClassInfo $part): bool => $this->source->declaration($project, $part) === null);

        if ($unread !== null) {
            return new KeyCast($type, new Doubt("Cannot read {$unread->name}, which may decide whether the model increments its key.", $unread->location));
        }

        // A method the model declares overrides those of HasUuids and HasUlids, which override the property.
        $incrementing = $this->keyless($parts)
            ? false
            : $this->decided($project, $parts) ?? $this->uniqueIds($classes, $model) ?? $this->incrementing($project, $parts);

        return match (true) {
            $incrementing === true => new KeyCast($type),
            $incrementing === false => new KeyCast(),
            default => new KeyCast($type, $incrementing),
        };
    }

    /**
     * Whether `key: false` of the nearest `#[Table]` leaves the model without a key, as the
     * `$primaryKey` of Model, `id`, is the one it replaces.
     *
     * @param list<ClassInfo> $parts
     */
    private function keyless(array $parts): bool
    {
        $attribute = array_find($parts, static fn(ClassInfo $part): bool => $part->attribute(self::TABLE) !== null)?->attribute(self::TABLE);
        $declared = array_find($parts, static fn(ClassInfo $part): bool => $part->property('primaryKey') !== null)?->property('primaryKey');

        return Ast::bool($attribute?->argument(1, 'key')) === false && ($declared === null || $declared->defaultString === 'id');
    }

    /**
     * A doubt when a method of the model, its traits or its parents decides whether the model
     * increments its key: one of Eloquent's own it declares, or one that sets the
     * `incrementing` property of an object.
     *
     * @param list<ClassInfo> $parts
     */
    private function decided(Project $project, array $parts): ?Doubt
    {
        foreach ($parts as $part) {
            foreach ($this->source->declaration($project, $part)?->getMethods() ?? [] as $method) {
                $doubt = $this->methodDoubt($part, $method);

                if ($doubt !== null) {
                    return $doubt;
                }
            }
        }

        return null;
    }

    /**
     * A doubt when the method is one of Eloquent's own that tell the key, or sets the
     * `incrementing` property of an object.
     */
    private function methodDoubt(ClassInfo $part, ClassMethod $method): ?Doubt
    {
        $where = "{$part->name}::{$method->name}()";

        if (in_array($method->name->toLowerString(), self::KEY_METHODS, true)) {
            return new Doubt("{$where}, which Nexus does not run, decides the key of the model.", new SourceLocation($part->location->file, $method->getStartLine()));
        }

        $write = new NodeFinder()->findFirst($method->stmts ?? [], $this->setsIncrementing(...));

        return $write === null ? null : new Doubt(
            "{$where} sets the incrementing property of a model, which Nexus does not follow.",
            new SourceLocation($part->location->file, $write->getStartLine()),
        );
    }

    /**
     * What HasUuids and HasUlids decide: getIncrementing() is false for a key uniqueIds()
     * names, which is the key unless the model's own uniqueIds(), which Nexus does not run,
     * names other columns; null for a model that uses neither.
     */
    private function uniqueIds(ClassIndex $classes, string $model): bool|Doubt|null
    {
        $part = $classes->declaringPart($model, 'uniqueIds');

        return match (true) {
            ! $this->eloquent->usesUniqueIds($classes, $model) => null,
            $part === null => false,
            default => new Doubt("{$part->name}::uniqueIds(), which Nexus does not run, decides whether the model increments its key.", $part->methodLocation('uniqueIds')),
        };
    }

    /**
     * Whether the model increments its key, as initializeModelAttributes() leaves
     * `$incrementing`: false with `#[WithoutIncrementing]`, else what the nearest `#[Table]`
     * says with its `incrementing` argument, else the default of the nearest class that
     * declares the property, true when none does; a doubt when the source does not spell a
     * value out.
     *
     * @param list<ClassInfo> $parts
     */
    private function incrementing(Project $project, array $parts): bool|Doubt
    {
        $table = array_find($parts, static fn(ClassInfo $part): bool => $part->attribute(self::TABLE) !== null);
        $argument = $table?->attribute(self::TABLE)?->argument(3, 'incrementing');

        return match (true) {
            array_any($parts, static fn(ClassInfo $part): bool => $part->attribute(self::WITHOUT_INCREMENTING) !== null) => false,
            $table !== null && $argument !== null && ! Ast::isNull($argument) => Ast::bool($argument) ?? new Doubt(
                "Cannot read the incrementing of the #[Table] attribute of {$table->name}: Nexus reads true or false.",
                new SourceLocation($table->location->file, $argument->getStartLine()),
            ),
            default => $this->property($project, $parts),
        };
    }

    /**
     * The default of `$incrementing` in the nearest class that declares it: true when none
     * does, as in Model, and false when it is declared without one, as null turns it off.
     *
     * @param list<ClassInfo> $parts
     */
    private function property(Project $project, array $parts): bool|Doubt
    {
        $part = array_find($parts, static fn(ClassInfo $part): bool => $part->property('incrementing') !== null);
        $declaration = $part === null ? null : $this->source->declaration($project, $part);

        if ($part === null || $declaration === null) {
            return true;
        }

        $default = Ast::propertyDefault($declaration, 'incrementing');

        return $default === null ? false : KnownValues::in($declaration)->bool($default) ?? new Doubt(
            "Cannot read the \$incrementing of {$part->name}: Nexus reads true or false.",
            new SourceLocation($part->location->file, $default->getStartLine()),
        );
    }

    private function setsIncrementing(Node $node): bool
    {
        $target = $node instanceof Assign || $node instanceof AssignOp || $node instanceof AssignRef ? $node->var : null;

        return $target instanceof PropertyFetch && $target->name instanceof Identifier && $target->name->toString() === 'incrementing';
    }
}
