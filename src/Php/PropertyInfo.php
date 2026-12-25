<?php

declare(strict_types=1);

namespace Nexus\Php;

/**
 * A property a class or a trait declares in its body, with its default value as far as the
 * source tells it, such as the `$table` of a model.
 */
final readonly class PropertyInfo
{
    /**
     * @param string|null $defaultString the default value, when it is a string the source spells
     *                                   out: a literal, a name such as `PostResource::class`, a
     *                                   constant of the class, or strings joined
     * @param bool $hasDefault whether the default is a value other than null, read or not
     */
    public function __construct(
        public string $name,
        public int $line,
        public ?string $defaultString = null,
        public bool $hasDefault = false,
    ) {}

    /**
     * Whether the property has a default the source does not spell out as a string, such as
     * a constant of another class.
     */
    public function hasUnreadableDefault(): bool
    {
        return $this->hasDefault && $this->defaultString === null;
    }
}
