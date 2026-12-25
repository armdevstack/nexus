<?php

declare(strict_types=1);

namespace Nexus\Benchmark;

use Nexus\Project\BoundedCommand;
use Nexus\Project\CommandStopped;

/**
 * The history of a git clone, read without hooks, the file system monitor or text conversion.
 */
final readonly class GitHistory
{
    private const array SAFE_CONFIG = ['-c', 'core.hooksPath=/dev/null', '-c', 'core.fsmonitor=false', '-c', 'core.quotePath=false'];

    private const array ENVIRONMENT = ['GIT_TERMINAL_PROMPT' => '0', 'GIT_OPTIONAL_LOCKS' => '0'];

    private const int PATHS_PER_COMMAND = 200;

    /**
     * @param BoundedCommand $command runs each git command with a time limit
     * @param string $clone the directory of the clone, where git runs unless a worktree is
     *                      named
     */
    public function __construct(
        private BoundedCommand $command,
        public string $clone,
    ) {}

    /**
     * Whether the clone lacks older history, so a full clone may replay other commits.
     *
     * @throws BacktestFailed
     */
    public function isShallow(): bool
    {
        return trim($this->git(['rev-parse', '--is-shallow-repository'])) === 'true';
    }

    /**
     * The full hash of the commit the ref names, such as HEAD, a branch or a tag; git fails
     * when it names no commit.
     *
     * @throws BacktestFailed
     */
    public function resolve(string $ref): string
    {
        return trim($this->git(['rev-parse', '--verify', '--end-of-options', "{$ref}^{commit}"]));
    }

    /**
     * @param list<string> $excluded directories whose PHP files do not count, relative to the
     *                               root of the clone
     *
     * @return list<string> up to the given number of commits from the commit back, newest
     *                      first: no merges, each changing a PHP file and with its parent in
     *                      the clone, so a shallow clone can be read as far as it goes
     *
     * @throws BacktestFailed
     */
    public function commits(string $commit, int $count, array $excluded = []): array
    {
        $outside = array_map(static fn(string $directory): string => ":(exclude){$directory}", $excluded);
        $changing = $this->lines($this->git(['rev-list', '--no-merges', "--max-count={$count}", $commit, '--', '*.php', ...$outside]));

        if ($changing === []) {
            return [];
        }

        // With a path, rev-list gives each commit the nearest earlier one that changes the path
        // as its parent, so the real parents are read without one. A commit at the edge of a
        // shallow clone is listed without its parent.
        $withParent = [];

        foreach ($this->lines($this->git(['rev-list', '--no-walk=unsorted', '--parents', ...$changing])) as $line) {
            $parts = explode(' ', $line);

            if (count($parts) > 1) {
                $withParent[$parts[0]] = true;
            }
        }

        return array_values(array_filter($changing, static fn(string $hash): bool => isset($withParent[$hash])));
    }

    /**
     * Checks the commit out, detached, in a new worktree of the clone at the directory, so the
     * clone's own working tree never changes.
     *
     * @throws BacktestFailed
     */
    public function addWorktree(string $directory, string $commit): void
    {
        $this->git(['worktree', 'add', '--quiet', '--detach', '--end-of-options', $directory, $commit]);
    }

    /**
     * Forgets the worktrees whose directories are gone, such as the one of a backtest that
     * was killed before it could remove its own.
     *
     * @throws BacktestFailed
     */
    public function pruneWorktrees(): void
    {
        $this->git(['worktree', 'prune']);
    }

    /**
     * Moves the worktree at the directory to the commit, detached, discarding any change made
     * in it.
     *
     * @throws BacktestFailed
     */
    public function checkout(string $directory, string $commit): void
    {
        $this->git(['checkout', '--quiet', '--detach', '--force', $commit], $directory);
    }

    /**
     * Removes from the worktree at the directory the files and directories git neither tracks
     * nor ignores, such as those a run of the tests left; ignored ones, such as vendor and
     * .env, stay.
     *
     * @throws BacktestFailed
     */
    public function clean(string $directory): void
    {
        $this->git(['clean', '-d', '--force', '--quiet'], $directory);
    }

    /**
     * Puts the files back in the worktree at the directory as the commit holds them, each of
     * which it must hold.
     *
     * @param list<string> $paths relative to the root of the clone
     *
     * @throws BacktestFailed
     */
    public function restore(string $directory, string $commit, array $paths): void
    {
        foreach (array_chunk($paths, self::PATHS_PER_COMMAND) as $chunk) {
            $this->git(['checkout', '--quiet', $commit, '--', ...$chunk], $directory);
        }
    }

    /**
     * Removes the worktree at the directory from the clone, with its files, even when they
     * changed.
     *
     * @throws BacktestFailed
     */
    public function removeWorktree(string $directory): void
    {
        $this->git(['worktree', 'remove', '--force', '--end-of-options', $directory]);
    }

    /**
     * @param list<string> $paths the paths to look in, relative to the root of the clone; all of
     *                            them when none is given
     *
     * @return list<ChangedFile> the files the commit changed, renames read as a deletion and an
     *                           addition
     *
     * @throws BacktestFailed
     */
    public function changedFiles(string $commit, array $paths = []): array
    {
        $fields = explode("\0", rtrim($this->git(['diff', '--name-status', '--no-renames', '--no-ext-diff', '-z', "{$commit}^", $commit, '--', ...$paths]), "\0"));
        $files = [];

        for ($index = 0; $index + 1 < count($fields); $index += 2) {
            $files[] = new ChangedFile($fields[$index], $fields[$index + 1]);
        }

        return $files;
    }

    /**
     * @param string $pattern a pattern of paths relative to the root of the clone, such as `.env*`
     *
     * @return list<string> the files of the clone's own working tree that match the pattern and
     *                      that git ignores, such as the .env file made for the project
     *
     * @throws BacktestFailed
     */
    public function ignored(string $pattern): array
    {
        return array_values(array_filter(explode("\0", $this->git(['ls-files', '--others', '--ignored', '--exclude-standard', '-z', '--', $pattern])), static fn(string $path): bool => $path !== ''));
    }

    /**
     * @return string the file as the commit stores it, read without text conversion or filters
     *
     * @throws BacktestFailed
     */
    public function show(string $commit, string $path): string
    {
        return $this->git(['cat-file', 'blob', "{$commit}:{$path}"]);
    }

    /**
     * @return list<string> the lines of git's output, without empty ones
     */
    private function lines(string $output): array
    {
        return array_values(array_filter(explode("\n", $output), static fn(string $line): bool => trim($line) !== ''));
    }

    /**
     * @param list<string> $arguments
     *
     * @throws BacktestFailed
     */
    private function git(array $arguments, ?string $directory = null): string
    {
        try {
            $process = $this->command->run(['git', ...self::SAFE_CONFIG, ...$arguments], $directory ?? $this->clone, self::ENVIRONMENT);
        } catch (CommandStopped $stopped) {
            throw BacktestFailed::stopped(['git', ...$arguments], $stopped);
        }

        if (! $process->isSuccessful()) {
            throw BacktestFailed::git($arguments, $process->getErrorOutput());
        }

        return $process->getOutput();
    }
}
