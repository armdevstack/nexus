<?php

declare(strict_types=1);

namespace Nexus\Php;

/**
 * How many more statements one job may unroll, shared by every loop and helper method it
 * expands, so that no source can make the work grow without bound.
 */
final class StatementBudget
{
    private bool $exceeded = false;

    /**
     * @param int $left how many statements the job may read in all
     */
    public function __construct(
        private int $left,
    ) {}

    /**
     * @return bool whether a statement may be read; false once the budget is spent
     */
    public function spend(): bool
    {
        if ($this->left === 0) {
            $this->exceeded = true;

            return false;
        }

        $this->left--;

        return true;
    }

    /**
     * Whether a statement was left unread because the budget was spent.
     */
    public function isExceeded(): bool
    {
        return $this->exceeded;
    }
}
