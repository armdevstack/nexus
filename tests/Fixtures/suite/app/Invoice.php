<?php

declare(strict_types=1);

namespace App;

final readonly class Invoice
{
    /**
     * @param list<int> $lines the price of each line, in cents
     */
    public function __construct(
        private array $lines,
    ) {}

    public function total(): int
    {
        return array_sum($this->lines);
    }

    public function discounted(int $percent): int
    {
        return intdiv($this->total() * (100 - $percent), 100);
    }
}
