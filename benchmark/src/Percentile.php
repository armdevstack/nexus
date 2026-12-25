<?php

declare(strict_types=1);

namespace Nexus\Benchmark;

/**
 * Percentiles of what the backtests measure, by the nearest rank: always one of the values
 * measured, never one between them.
 */
final class Percentile
{
    /**
     * @param list<int|float> $values
     * @param int $percentile from 0 to 100
     *
     * @return float the value at the percentile; 0 when there are none
     */
    public static function nearestRank(array $values, int $percentile): float
    {
        if ($values === []) {
            return 0.0;
        }

        sort($values);

        return (float) $values[max(0, (int) ceil($percentile / 100 * count($values)) - 1)];
    }
}
