<?php

declare(strict_types=1);

namespace Nexus\Mcp;

/**
 * The arguments of a call, read by name with the type the tool takes them in.
 */
final readonly class Arguments
{
    /**
     * @param array<array-key, mixed> $values what the client passed
     */
    private function __construct(
        private array $values,
    ) {}

    /**
     * @param array<array-key, mixed> $values what the client passed
     * @param list<string> $known the arguments the tool has
     *
     * @throws InvalidArguments when the client passed an argument the tool does not have
     */
    public static function of(array $values, array $known): self
    {
        $unknown = array_values(array_diff(array_map(strval(...), array_keys($values)), $known));

        if ($unknown !== []) {
            throw InvalidArguments::unknown($unknown, $known);
        }

        return new self($values);
    }

    /**
     * @return string|null the text of the argument; null when the call leaves it out
     *
     * @throws InvalidArguments when it is no text
     */
    public function string(string $name): ?string
    {
        $value = $this->values[$name] ?? null;

        if ($value !== null && ! is_string($value)) {
            throw InvalidArguments::mistyped($name, 'a string');
        }

        return $value;
    }

    /**
     * @return string the text of an argument the call must give, and not leave empty
     *
     * @throws InvalidArguments
     */
    public function required(string $name): string
    {
        $value = $this->string($name);

        if ($value === null || $value === '') {
            throw InvalidArguments::missing($name);
        }

        return $value;
    }

    /**
     * @return list<string> the texts of a list argument; none when the call leaves it out
     *
     * @throws InvalidArguments when it is no list of texts
     */
    public function strings(string $name): array
    {
        $value = $this->values[$name] ?? [];
        $strings = is_array($value) && array_is_list($value) ? array_filter($value, is_string(...)) : [];

        if (! is_array($value) || count($strings) !== count($value)) {
            throw InvalidArguments::mistyped($name, 'a list of strings');
        }

        return array_values($strings);
    }
}
