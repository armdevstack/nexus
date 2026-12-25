<?php

declare(strict_types=1);

use Nexus\Benchmark\BenchmarkApplication;
use Nexus\Benchmark\BenchmarkServices;
use Nexus\Benchmark\TestCommitResult;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * A runner for vendor/bin that stands in for the tests of the blog. Every test fails without
 * the .env files, one of them in a directory; the test of the inbox fails when the code files posts in the default category
 * and the test does not expect it, and the test of the newest posts when the controller holds
 * their docblock. It writes a JUnit log of every test, as Pest writes the class of a Pest test
 * and PHPUnit the file of its class, and copies the coverage report of the blog.
 */
function blogTestsRunner(): string
{
    $report = var_export(fixturePath('blog/build/coverage-xml'), true);

    return <<<PHP
        <?php

        \$read = static fn(string \$path): string => is_file(\$path) ? (string) file_get_contents(\$path) : '';
        \$failing = [
            'test_it_files_a_new_post_in_the_inbox' => str_contains(\$read('app/Services/PostPublisher.php'), 'defaultCategory') && ! str_contains(\$read('tests/Unit/PostPublisherTest.php'), 'defaultCategory'),
            'it lists the newest posts first' => str_contains(\$read('app/Http/Controllers/PostController.php'), 'The newest posts first.'),
        ];
        \$suites = [
            'Tests\\\\Feature\\\\PostTest' => ['tests/Feature/PostTest.php', ['it lists the newest posts first', 'it shows a post with its comments']],
            'Tests\\\\Unit\\\\PostPublisherTest' => [getcwd() . '/tests/Unit/PostPublisherTest.php', ['test_it_files_a_new_post_in_the_inbox', 'test_it_keeps_the_status with data set "draft"', 'test_it_keeps_the_status with data set "published"']],
            'Tests\\\\Unit\\\\CommentTest' => [getcwd() . '/tests/Unit/CommentTest.php', ['test_it_shortens_the_body']],
        ];
        \$log = '<testsuites>';

        foreach (\$suites as \$class => [\$file, \$names]) {
            \$log .= '<testsuite name="' . \$class . '" file="' . \$file . '">';

            foreach (\$names as \$name) {
                \$fails = ! is_file('.env') || ! is_file('.envs/testing') || (\$failing[\$name] ?? false);
                \$log .= '<testcase name="' . htmlspecialchars(\$name) . '" class="' . \$class . '">' . (\$fails ? '<failure>Failed.</failure>' : '') . '</testcase>';
            }

            \$log .= '</testsuite>';
        }

        foreach (\$argv as \$argument) {
            if (str_starts_with(\$argument, '--log-junit=')) {
                file_put_contents(substr(\$argument, 12), \$log . '</testsuites>');
            }

            if (str_starts_with(\$argument, '--coverage-xml=')) {
                \$target = substr(\$argument, 15);
                \$entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator({$report}, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
                mkdir(\$target, 0o755, true);

                foreach (\$entries as \$entry) {
                    \$copy = \$target . substr(\$entry->getPathname(), strlen({$report}));
                    \$entry->isDir() ? mkdir(\$copy) : copy(\$entry->getPathname(), \$copy);
                }
            }
        }

        PHP;
}

beforeEach(function (): void {
    $this->project = temporaryDirectory();
    copyDirectory(fixturePath('blog'), $this->project);
    writeFiles($this->project, ['.gitignore' => "/vendor/\n.env\n.envs/\n"]);
    runGit($this->project, 'init', '-q', '-b', 'main');
    runGit($this->project, 'add', '.');
    runGit($this->project, 'commit', '-q', '-m', 'Start');

    rewrite($this->project, 'app/Services/PostPublisher.php', 'inbox()', 'defaultCategory()');
    rewrite($this->project, 'tests/Unit/PostPublisherTest.php', 'public function test_it_files_a_new_post_in_the_inbox', "// Files it in the defaultCategory().\n    public function test_it_files_a_new_post_in_the_inbox");
    writeFiles($this->project, ['tests/Unit/CategoryTest.php' => "<?php\n"]);
    runGit($this->project, 'add', '.');
    runGit($this->project, 'commit', '-q', '-m', 'File new posts in the default category');

    rewrite($this->project, 'app/Http/Controllers/PostController.php', "    public function index()\n", "    /**\n     * The newest posts first.\n     */\n    public function index()\n");
    runGit($this->project, 'commit', '-q', '-am', 'Document the index');

    writeFiles($this->project, ['.env' => "APP_KEY=base64:c2VjcmV0\n", '.envs/testing' => "DB_CONNECTION=sqlite\n"]);
    $this->tools = temporaryDirectory();
    // A PHP that says it loads PCOV and otherwise is the PHP running the tests.
    $this->php = shellScript("{$this->tools}/php", "if [ \"\$1\" = \"-r\" ]; then echo; echo pcov; exit 0; fi\nexec " . escapeshellarg(PHP_BINARY) . ' "$@"');
    writeFiles($this->tools, ['composer' => "<?php\n\nis_dir('vendor/bin') || mkdir('vendor/bin', 0o755, true);\nfile_put_contents('vendor/bin/pest', " . var_export(blogTestsRunner(), true) . ");\n"]);
});

afterEach(function (): void {
    removeDirectory($this->project);
    removeDirectory($this->tools);
});

/**
 * @param array<string, mixed> $input
 */
function testBacktest(array $input): CommandTester
{
    $tester = new CommandTester(new BenchmarkApplication()->find('test-backtest'));
    $tester->execute($input, ['decorated' => false, 'capture_stderr_separately' => true]);

    return $tester;
}

it('checks that the command impact printed runs each test a change of the code broke', function (): void {
    $tester = testBacktest(['clones' => [$this->project], '--php' => $this->php, '--composer' => "{$this->tools}/composer", '--format' => 'json']);
    $commits = json_decode($tester->getDisplay(), true, flags: JSON_THROW_ON_ERROR)['projects'][0]['commits'];

    expect($tester->getStatusCode())->toBe(Command::FAILURE)
        ->and($tester->getErrorOutput())->toContain('M.')
        ->and(array_map(static fn(array $commit): array => array_diff_key($commit, ['commit' => true]), $commits))->toBe([
            [
                'failure' => null,
                'passed' => 6,
                'run' => 0,
                'run_every_test' => false,
                'broken' => ['Tests\Feature\PostTest::it lists the newest posts first'],
                'missed' => ['Tests\Feature\PostTest::it lists the newest posts first'],
            ],
            [
                'failure' => null,
                'passed' => 6,
                'run' => 3,
                'run_every_test' => false,
                'broken' => ['Tests\Unit\PostPublisherTest::test_it_files_a_new_post_in_the_inbox'],
                'missed' => [],
            ],
        ])
        ->and(explode("\n", trim(gitOutput($this->project, 'worktree', 'list'))))->toHaveCount(1);
});

it('sums the replay up per project', function (): void {
    $tester = testBacktest(['clones' => [$this->project], '--php' => $this->php, '--composer' => "{$this->tools}/composer", '--ref' => 'HEAD~1', '--commits' => '1']);
    $name = basename($this->project);

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and(flatten($tester->getDisplay()))->toContain(
            "{$name} " . substr(trim(gitOutput($this->project, 'rev-parse', 'HEAD~1')), 0, 10) . ' 1 0 1 1 1 1.000',
            "{$name} 6 50.0% / 50.0% 0",
            '[OK] The command impact printed runs every test the changes broke.',
        );
});

it('writes the summary as Markdown, with the tests the command missed', function (): void {
    $tester = testBacktest(['clones' => [$this->project], '--php' => $this->php, '--composer' => "{$this->tools}/composer", '--format' => 'markdown']);

    expect($tester->getStatusCode())->toBe(Command::FAILURE)
        ->and($tester->getDisplay())->toContain(
            "# Nexus for Laravel test backtest\n",
            "| Project | Head | Commits | Failed | Breaking | Broken | Run | Recall |\n| --- |",
            '| ' . basename($this->project) . ' | 6 | 0.0% / 50.0% | 0 |',
            "## Missed\n\n- " . basename($this->project) . ' ' . substr(trim(gitOutput($this->project, 'rev-parse', 'HEAD')), 0, 10) . " missed Tests\\Feature\\PostTest::it lists the newest posts first\n",
            "\nA test a change broke is missing from the command impact printed, or a commit could not be measured.",
        );
});

it('reports a commit that failed, but leaves it out when the replay stopped on it, as the signal stops its tests too', function (): void {
    writeFiles($this->tools, ['failing-composer' => "<?php\n\nfwrite(STDERR, 'The lock file is out of date.');\nexit(1);\n"]);
    $backtest = new BenchmarkServices()->testBacktest();
    $failures = fn(string $composer, bool $continues): array => array_map(
        static fn(TestCommitResult $commit): ?string => $commit->failure,
        $backtest->run($this->project, 'HEAD', 2, $this->php, "{$this->tools}/{$composer}", static fn(): bool => $continues)->commits,
    );

    expect($failures('failing-composer', true))->toBe(array_fill(0, 2, 'Nexus\Benchmark\BacktestFailed: composer install failed: The lock file is out of date.'))
        ->and($failures('failing-composer', false))->toBe([])
        ->and($failures('composer', false))->toBe([null])
        ->and(explode("\n", trim(gitOutput($this->project, 'worktree', 'list'))))->toHaveCount(1);
});

it('says that the PHP of the tests records no coverage', function (): void {
    $php = shellScript("{$this->tools}/php-without-coverage", "if [ \"\$1\" = \"-r\" ]; then echo; echo none; exit 0; fi\nexec " . escapeshellarg(PHP_BINARY) . ' "$@"');

    $tester = testBacktest(['clones' => [$this->project], '--php' => $php, '--composer' => "{$this->tools}/composer"]);

    expect($tester->getStatusCode())->toBe(Command::FAILURE)
        ->and(flatten($tester->getErrorOutput()))->toContain('has no coverage driver.')
        ->and(explode("\n", trim(gitOutput($this->project, 'worktree', 'list'))))->toHaveCount(1);
});
