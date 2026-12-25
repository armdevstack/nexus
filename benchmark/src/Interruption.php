<?php

declare(strict_types=1);

namespace Nexus\Benchmark;

use Symfony\Component\Console\SignalRegistry\SignalRegistry;

/**
 * Ctrl-C or SIGTERM during a replay. The first signal lets the commit being measured finish
 * and then stops the replay, so the worktree is removed and the report covers the commits
 * measured so far; a second one exits at once, and the shutdown function of {@see Worktree}
 * still removes the worktree.
 */
final class Interruption
{
    private ?int $signal = null;

    /**
     * @return list<int> the signals to listen for: none when PHP cannot catch signals
     */
    public function signals(): array
    {
        return SignalRegistry::isSupported() ? [SIGINT, SIGTERM] : [];
    }

    /**
     * @return int|false false for the first signal, so the replay goes on to the end of the
     *                   commit; for a second one, 128 plus its number, to exit with at once
     */
    public function receive(int $signal): int|false
    {
        if ($this->signal !== null) {
            return 128 + $signal;
        }

        $this->signal = $signal;

        return false;
    }

    /**
     * @return int|null 128 plus the number of the signal that stopped the replay; null while
     *                  none came
     */
    public function exitCode(): ?int
    {
        return $this->signal === null ? null : 128 + $this->signal;
    }
}
