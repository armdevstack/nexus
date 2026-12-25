<?php

declare(strict_types=1);

namespace Nexus\Php;

use PhpParser\Modifiers;

/**
 * Where a method can be called from: anywhere, the classes of its lineage, or its own class
 * only.
 */
enum Visibility
{
    /**
     * Callable from anywhere, the visibility of a method that states none.
     */
    case Public;

    /**
     * Callable from the class that declares or takes it, its parents and its children.
     */
    case Protected;

    /**
     * Callable from the class that declares or takes it only.
     */
    case Private;

    /**
     * @param int $modifiers the modifier flags of a method or of a trait adaptation
     *
     * @return self|null the visibility the flags state; null when they state none, as for an
     *                   alias that only renames a method
     */
    public static function of(int $modifiers): ?self
    {
        return match (true) {
            ($modifiers & Modifiers::PRIVATE) !== 0 => self::Private,
            ($modifiers & Modifiers::PROTECTED) !== 0 => self::Protected,
            ($modifiers & Modifiers::PUBLIC) !== 0 => self::Public,
            default => null,
        };
    }
}
