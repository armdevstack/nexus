<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Diagnostics\Doubt;
use Nexus\Graph\SourceLocation;

/**
 * A key Eloquent joins a relation of a model by, such as `user_id`, which
 * `return $this->belongsTo(User::class);` in Post::user() reads from a post: its column, the
 * model whose table holds it, and how Eloquent uses it.
 */
final readonly class RelationKey
{
    /**
     * @param string $relation the method that defines the relation, by the name the model has
     *                         it under
     * @param SourceLocation|null $location where the method is declared
     * @param RelationKeyKind $kind which key of the relation it is
     * @param string|null $column the column; null when Nexus cannot tell it
     * @param string $model the model whose table holds the column, fully qualified
     * @param AttributeAccess $access `Read` when Eloquent reads the key from a model it loaded,
     *                                `Query` when it names the column in the query of the
     *                                relation
     * @param Doubt|null $doubt why Nexus cannot tell the column
     */
    public function __construct(
        public string $relation,
        public ?SourceLocation $location,
        public RelationKeyKind $kind,
        public ?string $column,
        public string $model,
        public AttributeAccess $access,
        public ?Doubt $doubt = null,
    ) {}
}
