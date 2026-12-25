<?php

declare(strict_types=1);

namespace Nexus\Project;

use Closure;

/**
 * Reads what changed in a project from git. Git runs with the repository's configuration,
 * except for the settings that make it start other programs while it compares files: external
 * diff drivers, text conversion and the file system monitor.
 */
final readonly class Git
{
    private const array SAFE_CONFIG = ['-c', 'core.fsmonitor=false', '-c', 'core.quotePath=false'];

    /**
     * The pathspec that leaves out the index and the coverage report Nexus writes, which are
     * not changes to the project even where `.gitignore` does not name them.
     */
    private const string WITHOUT_NEXUS = ':(exclude)' . Project::NEXUS_DIRECTORY;

    /**
     * No prompts and no lock files; none of the variables `git rev-parse --local-env-vars`
     * lists, which a git hook or another git command sets and which would point git at
     * another repository, index or work tree than the project's; and none of the variables
     * that change how git reads a pathspec, which would turn the one that leaves out `.nexus`
     * into a path.
     */
    private const array ENVIRONMENT = [
        'GIT_TERMINAL_PROMPT' => '0',
        'GIT_OPTIONAL_LOCKS' => '0',
        'GIT_ALTERNATE_OBJECT_DIRECTORIES' => false,
        'GIT_CONFIG' => false,
        'GIT_CONFIG_PARAMETERS' => false,
        'GIT_CONFIG_COUNT' => false,
        'GIT_OBJECT_DIRECTORY' => false,
        'GIT_DIR' => false,
        'GIT_WORK_TREE' => false,
        'GIT_IMPLICIT_WORK_TREE' => false,
        'GIT_GRAFT_FILE' => false,
        'GIT_INDEX_FILE' => false,
        'GIT_NO_REPLACE_OBJECTS' => false,
        'GIT_REPLACE_REF_BASE' => false,
        'GIT_PREFIX' => false,
        'GIT_SHALLOW_FILE' => false,
        'GIT_COMMON_DIR' => false,
        'GIT_LITERAL_PATHSPECS' => false,
        'GIT_GLOB_PATHSPECS' => false,
        'GIT_NOGLOB_PATHSPECS' => false,
        'GIT_ICASE_PATHSPECS' => false,
    ];

    /**
     * @param BoundedCommand $command runs git within a timeout and an output limit
     */
    public function __construct(
        private BoundedCommand $command,
    ) {}

    /**
     * @return string a unified diff without context lines, from the merge base of the base
     *                revision and HEAD to the files on disk, with paths relative to the project,
     *                leaving out what Nexus writes in `.nexus`
     *
     * @throws GitFailed
     */
    public function diff(Project $project, string $base): string
    {
        self::checkBase($base);

        return $this->run($project, 'diff', [
            '--no-ext-diff', '--no-textconv', '--no-color', '--find-renames', '--unified=0', '--relative',
            '--src-prefix=a/', '--dst-prefix=b/', '--merge-base', '--end-of-options', $base, '--',
            self::WITHOUT_NEXUS,
        ]);
    }

    /**
     * @return list<string> the files in the project that git neither tracks nor ignores, but
     *                      for those Nexus writes in `.nexus`
     *
     * @throws GitFailed
     */
    public function untracked(Project $project): array
    {
        $output = $this->run($project, 'ls-files', ['--others', '--exclude-standard', '-z', '--', '.', self::WITHOUT_NEXUS]);

        return array_values(array_filter(explode("\0", $output), static fn(string $path): bool => $path !== ''));
    }

    /**
     * The commit where HEAD branched from the base revision, the one `diff()` compares from.
     *
     * @throws GitFailed
     */
    public function mergeBase(Project $project, string $base): string
    {
        self::checkBase($base);

        return trim($this->run($project, 'merge-base', ['--end-of-options', $base, 'HEAD']));
    }

    /**
     * The files of the project at the commit that the filter wants: regular files only, never
     * a symbolic link or a submodule, and nothing in `.nexus`. Git reads them from its objects
     * and changes nothing in the repository or the work tree.
     *
     * @param Closure(string): bool $wanted takes the path of a file relative to the project
     *
     * @return array<string, string> the content of each file by its path relative to the
     *                               project, a path that stays inside the directory it is
     *                               written in
     *
     * @throws GitFailed also when the commit holds a wanted file by a path that could lead
     *                   out of that directory, which only a crafted repository does
     */
    public function files(Project $project, string $commit, Closure $wanted): array
    {
        $objects = [];

        foreach ($this->tree($project, $commit) as [$object, $path]) {
            if ($wanted($path)) {
                $objects[self::safePath($path)] = $object;
            }
        }

        return $objects === [] ? [] : self::contents($this->run($project, 'cat-file', ['--batch'], implode("\n", $objects) . "\n"), array_keys($objects));
    }

    /**
     * @throws GitFailed when the revision is empty or starts with a dash
     */
    private static function checkBase(string $base): void
    {
        if ($base === '' || str_starts_with($base, '-')) {
            throw GitFailed::invalidBase($base);
        }
    }

    /**
     * The regular files of the project at the commit, but for those in `.nexus`.
     *
     * @return list<array{string, string}> the object of each file and its path relative to
     *                                     the project
     *
     * @throws GitFailed
     */
    private function tree(Project $project, string $commit): array
    {
        $files = [];

        foreach (explode("\0", $this->run($project, 'ls-tree', ['-r', '-z', '--end-of-options', $commit])) as $entry) {
            if (preg_match('/^10(?:0644|0755) blob ([0-9a-f]+)\t(.+)$/s', $entry, $match) === 1 && ! self::isNexus($match[2])) {
                $files[] = [$match[1], $match[2]];
            }
        }

        return $files;
    }

    /**
     * @throws GitFailed when the path is empty, absolute, holds a backslash, or names `.`, `..`
     *                   or `.git` on its way
     */
    private static function safePath(string $path): string
    {
        $unsafe = static fn(string $segment): bool => in_array(strtolower($segment), ['', '.', '..', '.git'], true);

        if (str_contains($path, '\\') || array_any(explode('/', $path), $unsafe)) {
            throw GitFailed::unsafePath($path);
        }

        return $path;
    }

    /**
     * @param list<string> $arguments
     *
     * @throws GitFailed
     */
    private function run(Project $project, string $command, array $arguments, ?string $input = null): string
    {
        try {
            $process = $this->command->run(['git', ...self::SAFE_CONFIG, $command, ...$arguments], $project->root, self::ENVIRONMENT, $input);
        } catch (CommandStopped $stopped) {
            throw GitFailed::stopped($command, $stopped);
        }

        if (! $process->isSuccessful()) {
            throw GitFailed::exited($command, $process->getExitCode(), $process->getErrorOutput());
        }

        return $process->getOutput();
    }

    private static function isNexus(string $path): bool
    {
        return $path === Project::NEXUS_DIRECTORY || str_starts_with($path, Project::NEXUS_DIRECTORY . '/');
    }

    /**
     * The content of each file `cat-file --batch` printed, in the order it was asked for them.
     *
     * @param list<string> $paths the path of each file asked for, in order
     *
     * @return array<string, string>
     *
     * @throws GitFailed when git printed something else than each file in turn
     */
    private static function contents(string $output, array $paths): array
    {
        $files = [];
        $offset = 0;

        foreach ($paths as $path) {
            $end = strpos($output, "\n", $offset);

            if ($end === false || preg_match('/^[0-9a-f]+ blob (\d+)$/', substr($output, $offset, $end - $offset), $header) !== 1) {
                throw GitFailed::unreadable('cat-file');
            }

            $files[$path] = substr($output, $end + 1, (int) $header[1]);
            $offset = $end + 1 + (int) $header[1] + 1;
        }

        return $files;
    }
}
