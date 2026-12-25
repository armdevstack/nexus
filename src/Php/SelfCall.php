<?php

declare(strict_types=1);

namespace Nexus\Php;

/**
 * The call on `$this` that starts the value a method returns, with the class its first
 * argument names and the strings its arguments hold, as `$this->hasMany(Comment::class)`
 * starts `return $this->hasMany(Comment::class)->latest();`.
 */
final readonly class SelfCall
{
    /**
     * @param string $method the method called, as written
     * @param string|null $class the class the first argument names with `::class` or as a
     *                           string, fully qualified, or `self` or `static` as written;
     *                           null for any other argument, or none
     * @param array<int|string, string|null>|null $arguments every argument the call passes, by
     *                                                       its position or, passed by name, by
     *                                                       the name of its parameter: the
     *                                                       string it holds when the source
     *                                                       tells, else null; one that is the
     *                                                       constant null is left out, as if
     *                                                       not passed. Null when the call
     *                                                       unpacks an argument, which leaves
     *                                                       no position known
     */
    public function __construct(
        public string $method,
        public ?string $class,
        public ?array $arguments,
    ) {}

    /**
     * Whether the call passes the argument, at the position or by the name of its parameter;
     * a call that unpacks an argument may pass any.
     */
    public function passes(int $position, string $name): bool
    {
        return $this->arguments === null || array_key_exists($position, $this->arguments) || array_key_exists($name, $this->arguments);
    }

    /**
     * @return string|null the string the argument at the position or by the name of its
     *                     parameter holds, when the source tells; null when it does not, or
     *                     the call does not pass the argument
     */
    public function string(int $position, string $name): ?string
    {
        return $this->arguments[$position] ?? $this->arguments[$name] ?? null;
    }
}
