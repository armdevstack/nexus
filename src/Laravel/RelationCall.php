<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Diagnostics\Doubt;
use Nexus\Graph\SourceLocation;
use Nexus\Php\SelfCall;

/**
 * A relation a method of a model returns, as {@see RelationKeys} reads its keys: the model it
 * is defined on, the method by the name the model has it under, the model it relates to, and
 * the call on the model that makes it.
 */
final readonly class RelationCall
{
    /**
     * @param string $model the model the method is called on, fully qualified
     * @param string $method the name the model has the method under, which Eloquent takes for
     *                       the name of a relation the call does not name
     * @param SourceLocation|null $location where the method is declared
     * @param string $related the model the relation gives, fully qualified
     * @param SelfCall $call the call that makes the relation, such as
     *                       `$this->belongsTo(User::class)`
     */
    public function __construct(
        public string $model,
        public string $method,
        public ?SourceLocation $location,
        public string $related,
        public SelfCall $call,
    ) {}

    /**
     * The string the call passes, at the position or by the name of its parameter: null when
     * it passes none, and why Nexus cannot tell when the source does not tell.
     *
     * @param string $what what the argument is, as a doubt names it, such as `foreign key`
     */
    public function passed(int $position, string $name, string $what): string|Doubt|null
    {
        if (! $this->call->passes($position, $name)) {
            return null;
        }

        return $this->call->string($position, $name) ?? new Doubt(
            "Nexus cannot tell the {$what} {$this->model}::{$this->method}() passes: the source does not spell it out as a string.",
            $this->location,
        );
    }

    /**
     * The key of the relation the column is. A column named with its table, as `comments.post_id`,
     * which Eloquent takes as it is, may be in a table the model joins; Nexus does not follow it.
     *
     * @param string|Doubt $column the column, or why Nexus cannot tell it
     * @param string $model the model whose table holds the column
     */
    public function key(RelationKeyKind $kind, string|Doubt $column, string $model, AttributeAccess $access): RelationKey
    {
        if (is_string($column) && str_contains($column, '.')) {
            $column = new Doubt("{$this->model}::{$this->method}() names its {$kind->value} {$column} with a table, which Nexus does not follow.", $this->location);
        }

        return is_string($column)
            ? new RelationKey($this->method, $this->location, $kind, $column, $model, $access)
            : new RelationKey($this->method, $this->location, $kind, null, $model, $access, $column);
    }
}
