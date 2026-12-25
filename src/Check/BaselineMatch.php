<?php

declare(strict_types=1);

namespace Nexus\Check;

/**
 * The findings of a run held against a baseline: the new ones, how many it accepted, and the
 * findings it accepts that the run no longer found.
 */
final readonly class BaselineMatch
{
    /**
     * @param list<Finding> $findings those the baseline does not accept, sorted
     * @param int $accepted how many findings the baseline accepted
     * @param list<BaselineEntry> $resolved the findings of the baseline no finding took up,
     *                                      each with how many of them are gone
     */
    public function __construct(
        public array $findings,
        public int $accepted,
        public array $resolved,
    ) {}
}
