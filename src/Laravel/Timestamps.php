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
use PhpParser\NodeFinder;

/**
 * Reads the timestamp columns a model sets when it is saved, as HasTimestamps decides them:
 * the `$timestamps` property, the `#[WithoutTimestamps]` and `#[Table]` attributes, and the
 * `CREATED_AT` and `UPDATED_AT` constants, read from the source without running it.
 */
final readonly class Timestamps
{
    private const string WITHOUT_TIMESTAMPS = 'Illuminate\Database\Eloquent\Attributes\WithoutTimestamps';

    private const string TABLE = 'Illuminate\Database\Eloquent\Attributes\Table';

    /**
     * @param ClassSource $source reads the declarations of the model, its traits and parents
     */
    public function __construct(
        private ClassSource $source,
    ) {}

    /**
     * The columns Eloquent sets when it saves the model: none when the model turns timestamps
     * off, else those its constants name. A value the source does not spell out, and a method
     * that sets `$timestamps`, are a doubt, given with the columns the model sets if it uses
     * timestamps. The parts of the model are read one at a time, so their trees are not all
     * held at once.
     */
    public function of(Project $project, ClassIndex $classes, string $model): ModelTimestamps
    {
        $parts = $classes->parts($model);
        $unread = array_find($parts, fn(ClassInfo $part): bool => $this->source->declaration($project, $part) === null);

        if ($unread !== null) {
            return new ModelTimestamps(doubt: new Doubt("Cannot read {$unread->name}, which may decide the timestamps of the model.", $unread->location));
        }

        $used = $this->written($project, $parts) ?? $this->used($project, $parts);

        if ($used === false) {
            return new ModelTimestamps();
        }

        $createdAt = $this->column($project, $parts, 'CREATED_AT', 'created_at');
        $updatedAt = $this->column($project, $parts, 'UPDATED_AT', 'updated_at');
        $doubt = array_find([$used, $createdAt, $updatedAt], static fn(mixed $read): bool => $read instanceof Doubt);

        // With a doubt, the columns are those the model would set: a constant Nexus cannot read stands for its default.
        return new ModelTimestamps(
            $createdAt instanceof Doubt ? 'created_at' : $createdAt,
            $updatedAt instanceof Doubt ? 'updated_at' : $updatedAt,
            $doubt instanceof Doubt ? $doubt : null,
        );
    }

    /**
     * Whether the model uses timestamps, as initializeHasTimestamps() leaves `$timestamps`:
     * the default of the nearest class that declares it, which the attributes turn off only
     * when it is true; a doubt when the source does not spell a value out.
     *
     * @param list<ClassInfo> $parts
     */
    private function used(Project $project, array $parts): bool|Doubt
    {
        $part = array_find($parts, static fn(ClassInfo $part): bool => $part->property('timestamps') !== null);
        $declaration = $part === null ? null : $this->source->declaration($project, $part);

        if ($part !== null && $declaration !== null) {
            $default = Ast::propertyDefault($declaration, 'timestamps');
            // A property declared without a default holds null, which turns timestamps off.
            $used = $default === null ? false : KnownValues::in($declaration)->bool($default);

            if ($used !== true) {
                return $used ?? new Doubt(
                    "Cannot read the \$timestamps of {$part->name}: Nexus reads true or false.",
                    new SourceLocation($part->location->file, $part->property('timestamps')->line ?? $part->location->line),
                );
            }
        }

        if (array_any($parts, static fn(ClassInfo $part): bool => $part->attribute(self::WITHOUT_TIMESTAMPS) !== null)) {
            return false;
        }

        return $this->tableAttribute($parts);
    }

    /**
     * What the nearest `#[Table]` attribute says with its `timestamps` argument; true when
     * there is none, or it says nothing.
     *
     * @param list<ClassInfo> $parts
     */
    private function tableAttribute(array $parts): bool|Doubt
    {
        $part = array_find($parts, static fn(ClassInfo $part): bool => $part->attribute(self::TABLE) !== null);
        $attribute = $part?->attribute(self::TABLE);
        $argument = $attribute?->argument(4, 'timestamps');

        if ($part === null || $attribute === null || $argument === null || Ast::isNull($argument)) {
            return true;
        }

        return Ast::bool($argument) ?? new Doubt(
            "Cannot read the timestamps of the #[Table] attribute of {$part->name}: Nexus reads true or false.",
            new SourceLocation($part->location->file, $attribute->line),
        );
    }

    /**
     * A doubt when a method of the model, its traits or its parents sets the `timestamps`
     * property of an object, which may turn them off for every save.
     *
     * @param list<ClassInfo> $parts
     */
    private function written(Project $project, array $parts): ?Doubt
    {
        foreach ($parts as $part) {
            foreach ($this->source->declaration($project, $part)?->getMethods() ?? [] as $method) {
                $write = new NodeFinder()->findFirst($method->stmts ?? [], $this->setsTimestamps(...));

                if ($write !== null) {
                    return new Doubt(
                        "{$part->name}::{$method->name}() sets the timestamps property of a model, which Nexus does not follow.",
                        new SourceLocation($part->location->file, $write->getStartLine()),
                    );
                }
            }
        }

        return null;
    }

    private function setsTimestamps(Node $node): bool
    {
        $target = $node instanceof Assign || $node instanceof AssignOp || $node instanceof AssignRef ? $node->var : null;

        return $target instanceof PropertyFetch && $target->name instanceof Identifier && $target->name->toString() === 'timestamps';
    }

    /**
     * The column the constant of the nearest class that declares it names; the default when
     * none does, null when the constant is null, a doubt when the source does not spell it out.
     *
     * @param list<ClassInfo> $parts
     */
    private function column(Project $project, array $parts, string $constant, string $default): string|Doubt|null
    {
        foreach ($parts as $part) {
            $declaration = $this->source->declaration($project, $part);
            $value = $declaration === null ? null : Ast::constantValue($declaration, $constant);

            if ($declaration === null || $value === null) {
                continue;
            }

            $values = KnownValues::in($declaration);

            return Ast::isNull($values->resolve($value)) ? null : $values->string($value) ?? new Doubt(
                "Cannot read the constant {$part->name}::{$constant}: Nexus reads a string or null.",
                new SourceLocation($part->location->file, $value->getStartLine()),
            );
        }

        return $default;
    }
}
