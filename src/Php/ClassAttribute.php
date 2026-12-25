<?php

declare(strict_types=1);

namespace Nexus\Php;

use PhpParser\Node\Expr;

/**
 * An attribute a class or trait declares, such as `#[Table('posts')]`.
 */
final readonly class ClassAttribute
{
    /**
     * @param string $name fully qualified
     * @param array<int|string, Expr> $arguments by position, or by name when named; each one
     *                                           the value the source gives it, as far as it
     *                                           can be read
     */
    public function __construct(
        public string $name,
        public int $line,
        private array $arguments,
    ) {}

    /**
     * @return list<Expr> every argument, in the order written, as
     *                    ReflectionAttribute::getArguments() gives them to code that reads
     *                    the attribute without creating it
     */
    public function arguments(): array
    {
        return array_values($this->arguments);
    }

    /**
     * @return list<Expr> the arguments passed by position, in order, as a variadic parameter
     *                    takes them
     */
    public function positional(): array
    {
        return array_values(array_filter($this->arguments, is_int(...), ARRAY_FILTER_USE_KEY));
    }

    /**
     * @return Expr|null the argument, or null when it is not passed
     */
    public function argument(int $position, string $name): ?Expr
    {
        return $this->arguments[$name] ?? $this->arguments[$position] ?? null;
    }
}
