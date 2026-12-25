<?php

declare(strict_types=1);

namespace Nexus\Laravel;

/**
 * A relation a method of a model defines: the model it relates to, and whether it gives one
 * model of it or many.
 */
final readonly class ModelRelation
{
    /**
     * @param string $related the model the relation gives, fully qualified
     * @param bool $one whether it gives one model, as `belongsTo()` does, rather than a
     *                  collection of them, as `hasMany()` does
     */
    public function __construct(
        public string $related,
        public bool $one,
    ) {}
}
