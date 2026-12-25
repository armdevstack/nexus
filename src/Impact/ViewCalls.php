<?php

declare(strict_types=1);

namespace Nexus\Impact;

use Nexus\Php\ClassIndex;
use Nexus\Php\ReachedMethod;

/**
 * The methods of the project the PHP of the views calls, each with the methods it may run and
 * those they reach, for a change in that code to reach the views that call it.
 */
final readonly class ViewCalls
{
    /**
     * @param array<string, list<string>> $views each view that calls a method of the project =>
     *                                           its calls that may run one, as
     *                                           `BladeCall::key()` gives them, in the order it
     *                                           makes them
     * @param array<string, list<ReachedMethod>> $reached each such call => the methods of the
     *                                                    project it may run and those they
     *                                                    reach
     */
    public function __construct(
        public array $views = [],
        public array $reached = [],
    ) {}

    /**
     * @return array<string, non-empty-list<CodeChange>> each view whose calls run changed code
     *                                                   => the changes, each once, as
     *                                                   `CodeChanges::runBy()` tells them, in
     *                                                   the order of the calls, by view
     */
    public function changedBy(CodeChanges $code, ClassIndex $classes): array
    {
        $byCall = array_map(static fn(array $reached): array => $code->runBy($reached, $classes), $this->reached);
        $changed = [];

        foreach ($this->views as $view => $calls) {
            $changes = self::merged(array_map(static fn(string $call): array => $byCall[$call] ?? [], $calls));

            if ($changes !== []) {
                // A view named as a number, such as errors' 404, is an integer key.
                $changed[strval($view)] = $changes;
            }
        }

        return $changed;
    }

    /**
     * @param list<list<CodeChange>> $changes
     *
     * @return list<CodeChange> each change once, in the order they come
     */
    private static function merged(array $changes): array
    {
        $merged = [];

        foreach (array_merge(...$changes) as $change) {
            $merged[$change->key()] ??= $change;
        }

        return array_values($merged);
    }
}
