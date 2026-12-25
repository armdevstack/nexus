<?php

declare(strict_types=1);

use Nexus\Benchmark\BenchmarkApplication;
use Nexus\Benchmark\BenchmarkServices;
use Nexus\Benchmark\CommitResult;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Process\Process;

beforeEach(function (): void {
    $this->project = temporaryDirectory();
    copyDirectory(fixturePath('blog'), $this->project);
    runGit($this->project, 'init', '-q', '-b', 'main');
    runGit($this->project, 'add', '.');
    runGit($this->project, 'commit', '-q', '-m', 'Start');

    rewrite($this->project, 'app/Repositories/EloquentTagRepository.php', '->tagIds($post))->get()', "->tagIds(\$post))->orderBy('name')->get()");
    rewrite($this->project, 'app/Models/Post.php', "'status']", "'status', 'slug']");
    rewrite($this->project, 'app/Http/Controllers/PostController.php', "    public function index()\n", "    /**\n     * The newest posts first.\n     */\n    public function index()\n");
    writeFiles($this->project, ['tests/Feature/PostTest.php' => "<?php\n\nit('lists posts', fn () => true);\n"]);
    runGit($this->project, 'add', '.');
    runGit($this->project, 'commit', '-q', '-m', 'Order tags by name');

    rewrite($this->project, 'app/Services/PostPublisher.php', 'inbox()', 'defaultCategory()');
    runGit($this->project, 'commit', '-q', '-am', 'Rename the inbox');
});

afterEach(function (): void {
    removeDirectory($this->project);
});

/**
 * @param array<string, mixed> $input
 */
function backtest(array $input): CommandTester
{
    $tester = new CommandTester(new BenchmarkApplication()->find('backtest'));
    $tester->execute($input, ['decorated' => false, 'capture_stderr_separately' => true]);

    return $tester;
}

it('replays each commit with a parent and finds what the oracle finds', function (): void {
    $tester = backtest(['clones' => [$this->project], '--format' => 'json']);
    $commits = json_decode($tester->getDisplay(), true, flags: JSON_THROW_ON_ERROR)['projects'][0]['commits'];
    $summary = array_map(static fn(array $commit): array => [
        'php_files' => $commit['php_files'],
        'cosmetic' => $commit['cosmetic'],
        'not_traced' => $commit['not_traced'],
        'methods' => $commit['methods'],
        'bodies' => $commit['bodies'],
        'failure' => $commit['failure'],
    ], $commits);

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and($tester->getErrorOutput())->toContain('..')
        ->and(flatten($tester->getDisplay()))->toContain('"shallow": false')
        ->and($summary)->toBe([
            [
                'php_files' => 1,
                'cosmetic' => 0,
                'not_traced' => [],
                'methods' => ['both' => 2, 'only_nexus' => [], 'only_oracle' => []],
                'bodies' => ['both' => 1, 'only_nexus' => [], 'only_oracle' => []],
                'failure' => null,
            ],
            [
                'php_files' => 4,
                'cosmetic' => 1,
                'not_traced' => ['tests' => 1],
                'methods' => ['both' => 1, 'only_nexus' => [], 'only_oracle' => []],
                'bodies' => ['both' => 1, 'only_nexus' => [], 'only_oracle' => []],
                'failure' => null,
            ],
        ]);
});

it('sums the replay up per project', function (): void {
    $tester = backtest(['clones' => [$this->project], '--commits' => '1']);
    $name = basename($this->project);

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and(flatten($tester->getDisplay()))->toContain(
            "{$name} " . substr(trim(gitOutput($this->project, 'rev-parse', 'HEAD')), 0, 10) . ' 1 0 2 1.000 1.000 1 1.000 1.000',
            "{$name} 1 0.0% 0 / 0 / 0 / 0 / 0",
            '[OK] Nexus placed every commit as the oracle did.',
        );
});

it('writes the summary as markdown, to keep with the code', function (): void {
    $tester = backtest(['clones' => [$this->project], '--format' => 'markdown']);

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and($tester->getDisplay())->toContain(
            "# Nexus for Laravel backtest\n",
            "| Project | Head | Commits | Failed | Methods | Precision | Recall | Bodies | Precision | Recall |\n| --- |",
            '| ' . basename($this->project) . ' | 5 | 20.0% | 1 / 0 / 0 / 0 / 0 |',
            "\nNexus placed every commit as the oracle did.",
        );
});

it('stops after the commit being measured when it is interrupted, and cleans up', function (): void {
    $command = new BenchmarkApplication()->find('backtest');
    $command->handleSignal(SIGINT);
    $tester = new CommandTester($command);
    $tester->execute(['clones' => [$this->project], '--format' => 'json'], ['capture_stderr_separately' => true]);

    expect($tester->getStatusCode())->toBe(128 + SIGINT)
        ->and(flatten($tester->getErrorOutput()))->toContain('Stopped. The report covers the commits measured so far.')
        ->and(json_decode($tester->getDisplay(), true, flags: JSON_THROW_ON_ERROR)['projects'][0]['commits'])->toHaveCount(1)
        ->and(explode("\n", trim(gitOutput($this->project, 'worktree', 'list'))))->toHaveCount(1);
})->skip(! defined('SIGINT'), 'signals need the pcntl extension');

it('warns that a shallow clone may replay other commits than a full clone', function (): void {
    $clone = temporaryDirectory();

    try {
        new Process(['git', 'clone', '-q', '--depth=2', "file://{$this->project}", $clone])->mustRun();
        $tester = backtest(['clones' => [$clone]]);

        expect($tester->getStatusCode())->toBe(Command::SUCCESS)
            ->and(flatten($tester->getDisplay()))->toContain('Shallow clones', basename($clone) . ' is a shallow clone, so a full clone may replay other commits.');
    } finally {
        removeDirectory($clone);
    }
});

it('starts from a new worktree when a checkout was stopped half way', function (): void {
    // A git command stopped by its timeout leaves the lock it held behind.
    $lockTheWorktree = function (): bool {
        foreach (glob("{$this->project}/.git/worktrees/*", GLOB_ONLYDIR) ?: [] as $worktree) {
            touch("{$worktree}/index.lock");
        }

        return true;
    };

    $result = new BenchmarkServices()->backtest()->run($this->project, 'HEAD', 2, $lockTheWorktree);

    expect(array_map(static fn(CommitResult $commit): ?string => $commit->failure, $result->commits))->toBe([null, null])
        ->and(explode("\n", trim(gitOutput($this->project, 'worktree', 'list'))))->toHaveCount(1);
});

it('says why a directory cannot be replayed', function (): void {
    $directory = temporaryDirectory();

    try {
        $tester = backtest(['clones' => [$directory]]);

        expect($tester->getStatusCode())->toBe(Command::FAILURE)
            ->and(flatten($tester->getErrorOutput()))->toContain('git rev-parse');
    } finally {
        removeDirectory($directory);
    }
});

it('says that a directory does not exist', function (): void {
    $tester = backtest(['clones' => ["{$this->project}/missing"]]);

    expect($tester->getStatusCode())->toBe(Command::FAILURE)
        ->and(flatten($tester->getErrorOutput()))->toContain('missing does not exist.');
});

it('refuses a number of commits that is not a whole number above 0', function (): void {
    expect(backtest(['clones' => [$this->project], '--commits' => '0'])->getStatusCode())->toBe(Command::INVALID);
});

it('removes its worktree when it exits at once, and forgets one a killed run left', function (): void {
    $leftover = temporaryDirectory();
    removeDirectory($leftover);
    runGit($this->project, 'worktree', 'add', '-q', '--detach', $leftover, 'HEAD');
    removeDirectory($leftover);
    $script = temporaryDirectory();

    try {
        // A second Ctrl-C makes Symfony call exit() from the signal handler, mid-run.
        writeFiles($script, ['exit.php' => "<?php\n\nrequire '" . dirname(__DIR__, 2) . "/vendor/autoload.php';\n\n"
            . "new Nexus\\Benchmark\\BenchmarkServices()->backtest()->run(\$argv[1], 'HEAD', 2, static fn(): bool => exit(130));\n"]);
        $process = new Process([PHP_BINARY, "{$script}/exit.php", $this->project]);
        $process->run();

        expect($process->getExitCode())->toBe(130)
            ->and(explode("\n", trim(gitOutput($this->project, 'worktree', 'list'))))->toHaveCount(1);
    } finally {
        removeDirectory($script);
    }
});
