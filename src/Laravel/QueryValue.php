<?php

declare(strict_types=1);

namespace Nexus\Laravel;

/**
 * What an expression of Eloquent code holds, as far as the source tells: a query of a model,
 * or the models a query gives.
 */
final readonly class QueryValue
{
    /**
     * @param string $model the model the query is of
     * @param bool $results whether the expression holds models, one or a collection or a page
     *                      of them, rather than a query that has not run
     * @param bool $shaped whether the query picks or adds columns of its own, such as
     *                     select(), withCount() or a join, so that the models may hold
     *                     attributes their table does not have
     * @param bool $one whether the models are one model, or none, rather than a collection or
     *                  a page of them
     */
    public function __construct(
        public string $model,
        public bool $results,
        public bool $shaped = false,
        public bool $one = false,
    ) {}

    /**
     * Whether the other value is of the same model, in the same state: a query, or the models
     * it gives, with the same columns, whether one model or more.
     */
    public function equals(?self $other): bool
    {
        return $other !== null && $other->model === $this->model && $other->results === $this->results && $other->shaped === $this->shaped;
    }
}
