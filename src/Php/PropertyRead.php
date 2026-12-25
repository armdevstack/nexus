<?php

declare(strict_types=1);

namespace Nexus\Php;

use PhpParser\Node\Expr;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;

/**
 * A property the code reads from a variable, such as `$this->posts` or `$order->customer`,
 * also through other properties on the way, as in `$this->order->customer`.
 */
final readonly class PropertyRead
{
    /**
     * @param string $variable the variable the properties are read from, without the `$`
     * @param list<string> $properties the properties read from it, in order: at least one
     */
    public function __construct(
        public string $variable,
        public array $properties,
    ) {}

    /**
     * @return self|null null for a value that is no property read from a variable, such as
     *                   a static property, or one whose name the code does not write
     */
    public static function of(Expr $value): ?self
    {
        $properties = [];

        while (($value instanceof PropertyFetch || $value instanceof NullsafePropertyFetch) && $value->name instanceof Identifier) {
            array_unshift($properties, $value->name->toString());
            $value = $value->var;
        }

        return $properties !== [] && $value instanceof Variable && is_string($value->name) ? new self($value->name, $properties) : null;
    }

    /**
     * Identifies the read by its variable and its properties, such as `$this->order->customer`.
     */
    public function key(): string
    {
        return implode('->', ["\${$this->variable}", ...$this->properties]);
    }
}
