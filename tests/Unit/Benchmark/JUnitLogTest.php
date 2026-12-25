<?php

declare(strict_types=1);

use Nexus\Benchmark\BacktestFailed;
use Nexus\Benchmark\JUnitLog;
use Nexus\Benchmark\RanTest;
use Nexus\Benchmark\TestRun;

/**
 * Reads the log written into a temporary directory, as if the tests had run in /project.
 */
function readLog(string $xml): TestRun
{
    $directory = temporaryDirectory();
    writeFiles($directory, ['junit.xml' => $xml]);

    try {
        return new JUnitLog()->read("{$directory}/junit.xml", '/project');
    } finally {
        removeDirectory($directory);
    }
}

it('reads the tests PHPUnit ran, with the file of their class relative to the project', function (): void {
    $run = readLog(<<<'XML'
        <?xml version="1.0" encoding="UTF-8"?>
        <testsuites>
          <testsuite name="/project/phpunit.xml" tests="5">
            <testsuite name="Unit" tests="5">
              <testsuite name="Tests\Unit\PostTest" file="/project/tests/Unit/PostTest.php" tests="5">
                <testsuite name="Tests\Unit\PostTest::test_title" tests="2">
                  <testcase name="test_title with data set &quot;draft&quot;" file="/project/tests/Unit/PostTest.php" line="8" class="Tests\Unit\PostTest" classname="Tests.Unit.PostTest" assertions="1" time="0.000110"/>
                  <testcase name="test_title with data set #0" file="/project/tests/Unit/PostTest.php" line="8" class="Tests\Unit\PostTest" classname="Tests.Unit.PostTest" assertions="1" time="0.000178">
                    <failure type="PHPUnit\Framework\ExpectationFailedException">Failed asserting that two strings are identical.</failure>
                  </testcase>
                </testsuite>
                <testcase name="test_error" file="/project/tests/Unit/BaseTest.php" line="9" class="Tests\Unit\PostTest" classname="Tests.Unit.PostTest" assertions="0" time="0.000090">
                  <error type="RuntimeException">RuntimeException: boom</error>
                </testcase>
                <testcase name="test_ok" file="/project/tests/Unit/PostTest.php" line="10" class="Tests\Unit\PostTest" classname="Tests.Unit.PostTest" assertions="1" time="0.000066"/>
                <testcase name="test_skip" file="/project/tests/Unit/PostTest.php" line="11" class="Tests\Unit\PostTest" classname="Tests.Unit.PostTest" assertions="0" time="0.000065">
                  <skipped/>
                </testcase>
              </testsuite>
              <testsuite name="Tests\Unit\EmptyTest" file="/project/tests/Unit/EmptyTest.php" tests="0"/>
              <testsuite name="Vendor\OutsideTest" file="/elsewhere/OutsideTest.php" tests="1">
                <testcase name="test_outside" class="Vendor\OutsideTest" classname="Vendor.OutsideTest" assertions="1" time="0.000066"/>
              </testsuite>
            </testsuite>
          </testsuite>
        </testsuites>
        XML);

    expect(describeTests($run))->toBe([
        'Tests\Unit\PostTest::test_title with data set "draft" | tests/Unit/PostTest.php | passed',
        'Tests\Unit\PostTest::test_title with data set #0 | tests/Unit/PostTest.php | failed',
        'Tests\Unit\PostTest::test_error | tests/Unit/PostTest.php | failed',
        'Tests\Unit\PostTest::test_ok | tests/Unit/PostTest.php | passed',
        'Tests\Unit\PostTest::test_skip | tests/Unit/PostTest.php | skipped',
        'Vendor\OutsideTest::test_outside |  | passed',
    ])
        ->and(array_map(static fn(RanTest $test): string => $test->name, $run->passed()))->toBe(['test_title with data set "draft"', 'test_ok', 'test_outside'])
        ->and(array_map(static fn(RanTest $test): string => $test->name, $run->failed()))->toBe(['test_title with data set #0', 'test_error']);
});

it('reads the tests Pest ran, by the class it prints and their descriptions', function (): void {
    $run = readLog(<<<'XML'
        <?xml version="1.0" encoding="UTF-8"?>
        <testsuites>
          <testsuite name="/project/phpunit.xml" tests="3">
            <testsuite name="Feature" tests="3">
              <testsuite name="Tests\Feature\PostTest" file="tests/Feature/PostTest.php" tests="3">
                <testsuite name="it shows a post" tests="2">
                  <testcase name="it shows a post with data set &quot;dataset &quot;draft&quot;&quot;" file="tests/Feature/PostTest.php::it shows a post with data set &quot;dataset &quot;draft&quot;&quot;" class="Tests\Feature\PostTest" classname="Tests.Feature.PostTest" assertions="1" time="0.007149"/>
                  <testcase name="it shows a post with data set &quot;dataset &quot;published&quot;&quot;" file="tests/Feature/PostTest.php::it shows a post with data set &quot;dataset &quot;published&quot;&quot;" class="Tests\Feature\PostTest" classname="Tests.Feature.PostTest" assertions="1" time="0.006799">
                    <failure type="PHPUnit\Framework\ExpectationFailedException">Failed asserting that 2 is identical to 1.</failure>
                  </testcase>
                </testsuite>
                <testcase name="`drafts` → it keeps the author's name" file="tests/Feature/PostTest.php::`drafts` → it keeps the author's name" class="Tests\Feature\PostTest" classname="Tests.Feature.PostTest" assertions="1" time="0.000697"/>
              </testsuite>
            </testsuite>
          </testsuite>
        </testsuites>
        XML);

    expect(describeTests($run))->toBe([
        'Tests\Feature\PostTest::it shows a post with data set "dataset "draft"" | tests/Feature/PostTest.php | passed',
        'Tests\Feature\PostTest::it shows a post with data set "dataset "published"" | tests/Feature/PostTest.php | failed',
        "Tests\\Feature\\PostTest::`drafts` → it keeps the author's name | tests/Feature/PostTest.php | passed",
    ]);
});

it('refuses a log that is broken or not a JUnit log', function (string $xml, string $problem): void {
    expect(static fn(): TestRun => readLog($xml))->toThrow(BacktestFailed::class, $problem);
})->with([
    'broken' => ['<testsuites><testsuite>', 'is not a JUnit log of PHPUnit or Pest:'],
    'another root' => ['<phpunit/>', 'its root element is not <testsuites>.'],
]);

it('refuses a log that was never written', function (): void {
    expect(static fn(): TestRun => new JUnitLog()->read('/nonexistent/junit.xml', '/project'))
        ->toThrow(BacktestFailed::class, '/nonexistent/junit.xml is not a JUnit log of PHPUnit or Pest: it is not a readable file.');
});
