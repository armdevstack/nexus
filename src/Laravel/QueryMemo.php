<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Closure;
use Nexus\Php\FunctionScope;

/**
 * What {@see QueryResults} found each variable of a file to hold, kept for the file so that
 * every variable is followed once however many places use it, and a variable met again while
 * it is being followed, as in `$a = $b; $b = $a;`, reads as unknown instead of looping.
 */
final class QueryMemo
{
    /**
     * @var array<string, QueryValue|null> scope and variable => what it holds, null when the
     *                                     source does not show it
     */
    private array $values = [];

    /**
     * @var array<string, true> the variables being followed
     */
    private array $following = [];

    /**
     * What the variable of the scope holds: from the memo when it is known, unknown while it
     * is being followed, and else as the reader gives it, which is then kept.
     *
     * @param Closure(): ?QueryValue $read follows the variable
     */
    public function variable(FunctionScope $scope, string $name, Closure $read): ?QueryValue
    {
        $key = spl_object_id($scope) . "\0{$name}";

        if (array_key_exists($key, $this->values) || isset($this->following[$key])) {
            return $this->values[$key] ?? null;
        }

        $this->following[$key] = true;

        try {
            return $this->values[$key] = $read();
        } finally {
            unset($this->following[$key]);
        }
    }
}
