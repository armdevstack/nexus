<?php

declare(strict_types=1);

use Nexus\Benchmark\PrintedCommand;
use Nexus\Benchmark\RanTest;
use Nexus\Benchmark\TestCommitResult;
use Nexus\Benchmark\TestOutcome;
use Nexus\Benchmark\TestProjectResult;
use Nexus\Benchmark\TestRun;
use Nexus\Coverage\CoveredTest;
use Nexus\Coverage\TestFilterName;
use Nexus\Graph\Confidence;
use Nexus\Impact\SelectedTest;
use Nexus\Impact\TestSelection;

/**
 * The selection of one test method of the class, in the file.
 *
 * @param list<string> $shared the changed files every test can depend on
 */
function selectionOf(string $class, string $method, string $file, array $shared = []): TestSelection
{
    return new TestSelection([new SelectedTest(new CoveredTest("{$class}::{$method}", $method, $file, new TestFilterName($class, $method)), Confidence::Observed, 'ran it')], shared: $shared);
}

/**
 * A test of the post that ended as given.
 */
function postTest(string $name, TestOutcome $outcome, ?string $file = 'tests/Unit/PostTest.php'): RanTest
{
    return new RanTest('Tests\Unit\PostTest', $name, $file, $outcome);
}

it('runs the tests in the files the command names that its filter matches, every data set of them', function (): void {
    $command = PrintedCommand::of(selectionOf('Tests\Unit\PostTest', 'test_title', 'tests/Unit/PostTest.php'));

    expect($command->runs(postTest('test_title with data set "draft"', TestOutcome::Passed)))->toBeTrue()
        ->and($command->runs(postTest('test_title_is_long', TestOutcome::Passed)))->toBeFalse()
        ->and($command->runs(postTest('test_title', TestOutcome::Passed, 'tests/Unit/OtherPostTest.php')))->toBeFalse()
        ->and($command->runs(postTest('test_title', TestOutcome::Passed, null)))->toBeFalse()
        ->and($command->runsEveryTest)->toBeFalse();
});

it('runs every test when every test is to run, and every test of its files without a filter', function (): void {
    $everyTest = PrintedCommand::of(selectionOf('Tests\Unit\PostTest', 'test_title', 'tests/Unit/PostTest.php', ['composer.lock']));
    $wholeFiles = PrintedCommand::of(new TestSelection([new SelectedTest(new CoveredTest('t.phpt', 't.phpt', 'tests/Unit/PostTest.php', null), Confidence::Observed, 'ran it')]));

    expect($everyTest->runs(postTest('test_body', TestOutcome::Passed, null)))->toBeTrue()
        ->and($everyTest->runsEveryTest)->toBeTrue()
        ->and($wholeFiles->runs(postTest('test_body', TestOutcome::Passed)))->toBeTrue()
        ->and(PrintedCommand::of(new TestSelection())->runs(postTest('test_body', TestOutcome::Passed)))->toBeFalse();
});

it('counts as broken the tests that passed before the change and failed after it, and as missed those the command does not run', function (): void {
    $before = new TestRun([
        postTest('test_title', TestOutcome::Passed),
        postTest('test_body', TestOutcome::Passed),
        postTest('test_slug', TestOutcome::Failed),
        postTest('test_tags', TestOutcome::Skipped),
        postTest('test_author', TestOutcome::Passed),
    ]);
    $after = new TestRun([
        postTest('test_title', TestOutcome::Failed),
        postTest('test_body', TestOutcome::Failed),
        postTest('test_slug', TestOutcome::Failed),
        postTest('test_tags', TestOutcome::Failed),
        postTest('test_author', TestOutcome::Passed),
        postTest('test_author', TestOutcome::Passed),
    ]);

    $commit = TestCommitResult::measured('c1', $before, $after, PrintedCommand::of(selectionOf('Tests\Unit\PostTest', 'test_title', 'tests/Unit/PostTest.php')));

    expect([$commit->passed, $commit->run, $commit->runsEveryTest])->toBe([3, 1, false])
        ->and($commit->broken)->toBe(['Tests\Unit\PostTest::test_title', 'Tests\Unit\PostTest::test_body'])
        ->and($commit->missed)->toBe(['Tests\Unit\PostTest::test_body'])
        ->and($commit->runShare())->toBe(1 / 3)
        ->and($commit->runsBrokenTests())->toBeFalse()
        ->and(new TestCommitResult('c2')->runShare())->toBe(0.0);
});

it('sums the replay of the tests up per project, and keeps failures apart', function (): void {
    $project = new TestProjectResult('blog', 'abc', [
        new TestCommitResult('c4', passed: 10, run: 1, broken: ['a', 'b'], missed: ['b']),
        new TestCommitResult('c3', passed: 10, run: 10, runsEveryTest: true, broken: ['c']),
        TestCommitResult::failed('c2', 'BacktestFailed: PHPUnit wrote no JUnit log'),
        new TestCommitResult('c1', passed: 8, run: 2),
    ]);

    expect(array_map(static fn(TestCommitResult $commit): string => $commit->commit, $project->failed()))->toBe(['c2'])
        ->and([$project->breaking(), $project->broken(), $project->brokenRun(), $project->runningEveryTest()])->toBe([2, 3, 2, 1])
        ->and($project->recall())->toBe(2 / 3)
        ->and($project->percentile(static fn(TestCommitResult $commit): float => $commit->runShare(), 50))->toBe(0.25)
        ->and($project->runsBrokenTests())->toBeFalse()
        ->and(new TestProjectResult('blog', 'abc', [new TestCommitResult('c1', passed: 3)])->recall())->toBe(1.0)
        ->and(new TestProjectResult('blog', 'abc', [new TestCommitResult('c1', passed: 3)])->runsBrokenTests())->toBeTrue();
});
