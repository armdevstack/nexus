<?php

declare(strict_types=1);

namespace Nexus\Rules;

/**
 * What checking the rules of a project found.
 */
final readonly class RulesResult
{
    /**
     * @param list<Rule> $rules the rules checked
     * @param list<Violation> $violations by rule, then by route
     * @param int $routes how many routes the graph holds
     * @param list<string> $notes what kept a rule from holding every route, in words
     */
    public function __construct(
        public array $rules,
        public array $violations,
        public int $routes,
        public array $notes = [],
    ) {}
}
