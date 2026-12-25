<?php

declare(strict_types=1);

namespace Nexus\Api;

/**
 * Whether the JSON a value gives now is JSON a client of what it gave before takes: `fits`
 * when every JSON it gives now, it could give before, but for fields an object adds; `breaks`
 * when it may give JSON it could not; `untold` when Nexus cannot tell, as of a value it cannot
 * tell now.
 */
enum JsonFit: string
{
    case Fits = 'fits';
    case Breaks = 'breaks';
    case Untold = 'untold';

    /**
     * How every part fits: breaks where one breaks, untold where none breaks but one is
     * untold, else fits; fits where there is no part.
     */
    public static function all(self ...$fits): self
    {
        return match (true) {
            in_array(self::Breaks, $fits, true) => self::Breaks,
            in_array(self::Untold, $fits, true) => self::Untold,
            default => self::Fits,
        };
    }

    /**
     * How the best of the choices fits: fits where one fits, untold where none fits but one is
     * untold, else breaks; breaks where there is no choice.
     */
    public static function any(self ...$fits): self
    {
        return match (true) {
            in_array(self::Fits, $fits, true) => self::Fits,
            in_array(self::Untold, $fits, true) => self::Untold,
            default => self::Breaks,
        };
    }
}
