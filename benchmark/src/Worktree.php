<?php

declare(strict_types=1);

namespace Nexus\Benchmark;

/**
 * A temporary worktree of a clone, where a replay checks its commits out, so the clone's own
 * working tree never changes. The replay removes it when it ends; when PHP exits before, as
 * after a second Ctrl-C, its shutdown removes it.
 */
final readonly class Worktree
{
    private function __construct(
        private GitHistory $history,
        public string $directory,
    ) {}

    /**
     * Checks the commit out in a new worktree in the temporary directory, after forgetting the
     * worktrees of replays that were killed before they could remove their own.
     *
     * @throws BacktestFailed
     */
    public static function open(GitHistory $history, string $commit): self
    {
        $worktree = new self($history, sys_get_temp_dir() . '/nexus-backtest-' . bin2hex(random_bytes(8)));
        $history->pruneWorktrees();
        $history->addWorktree($worktree->directory, $commit);
        $worktree->removeOnExit();

        return $worktree;
    }

    /**
     * Moves the worktree to the commit, detached, discarding any change made in it.
     *
     * @throws BacktestFailed
     */
    public function checkout(string $commit): void
    {
        try {
            $this->history->checkout($this->directory, $commit);
        } catch (BacktestFailed) {
            // A checkout stopped half way leaves the worktree locked; without a new one, every
            // later commit would fail too.
            $this->history->removeWorktree($this->directory);
            $this->history->addWorktree($this->directory, $commit);
        }
    }

    /**
     * Removes the files and directories git neither tracks nor ignores, such as those a run of
     * the tests left; ignored ones, such as vendor and .env, stay.
     *
     * @throws BacktestFailed
     */
    public function clean(): void
    {
        $this->history->clean($this->directory);
    }

    /**
     * Puts the files back as the commit holds them, each of which it must hold.
     *
     * @param list<string> $paths relative to the root of the clone
     *
     * @throws BacktestFailed
     */
    public function restore(string $commit, array $paths): void
    {
        $this->history->restore($this->directory, $commit, $paths);
    }

    /**
     * Removes the worktree from the clone, with its files.
     *
     * @throws BacktestFailed
     */
    public function remove(): void
    {
        $this->history->removeWorktree($this->directory);
    }

    /**
     * A second Ctrl-C exits at once, without the finally that removes the worktree, but PHP
     * still runs its shutdown functions.
     */
    private function removeOnExit(): void
    {
        $history = $this->history;
        $directory = $this->directory;

        register_shutdown_function(static function () use ($history, $directory): void {
            if (! is_dir($directory)) {
                return;
            }

            try {
                $history->removeWorktree($directory);
            } catch (BacktestFailed) {
                // Exiting anyway; the next replay prunes what is left.
            }
        });
    }
}
