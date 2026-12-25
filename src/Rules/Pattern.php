<?php

declare(strict_types=1);

namespace Nexus\Rules;

/**
 * A name a rule writes, in which `*` stands for any text, none included: `can:*` for every
 * `can` middleware, `admin/*` for the routes under `admin/`.
 */
final readonly class Pattern
{
    /**
     * @param string $text the pattern as the rule writes it
     */
    public function __construct(
        public string $text,
    ) {}

    /**
     * Whether the pattern is all of the name, in the same case.
     */
    public function matches(string $name): bool
    {
        return preg_match('/^' . str_replace('\*', '.*', preg_quote($this->text, '/')) . '$/su', $name) === 1;
    }

    /**
     * Whether the pattern is all of one of the names.
     *
     * @param list<string> $names
     */
    public function matchesAny(array $names): bool
    {
        return array_any($names, $this->matches(...));
    }
}
