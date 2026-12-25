<?php

declare(strict_types=1);

use Nexus\Benchmark\JUnitLog;
use Nexus\Benchmark\RanTest;
use Nexus\Benchmark\TestRun;
use Nexus\Coverage\TestFilter;
use Nexus\Coverage\TestFilterName;
use Symfony\Component\Process\Process;

/**
 * Runs the tests with the runner and reads the JUnit log it writes.
 *
 * @param list<string> $command the test runner and its arguments
 */
function loggedRun(array $command, string $directory): TestRun
{
    new Process([PHP_BINARY, ...$command, "--log-junit={$directory}/junit.xml"], $directory)->run();

    return new JUnitLog()->read("{$directory}/junit.xml", $directory);
}

/**
 * @return list<string> the key of each test the filter of the names matches, as the runner
 *                      matches it
 */
function filtered(TestRun $run, TestFilterName ...$names): array
{
    $filter = (string) TestFilter::matching($names);

    return array_values(array_map(static fn(RanTest $test): string => $test->key(), array_filter($run->tests, static fn(RanTest $test): bool => preg_match($filter, $test->key()) === 1)));
}

it('reads each test PHPUnit ran as its filter knows it, with the file of its class and how it ended', function (): void {
    $root = temporaryDirectory();
    writeFiles($root, [
        'tests/Unit/PostTest.php' => <<<'PHP'
            <?php

            namespace Tests\Unit;

            use PHPUnit\Framework\Attributes\DataProvider;
            use PHPUnit\Framework\TestCase;

            final class PostTest extends TestCase
            {
                public static function titles(): array
                {
                    return ['draft' => ['a'], ['b']];
                }

                #[DataProvider('titles')]
                public function test_title(string $title): void
                {
                    $this->assertSame('a', $title);
                }

                public function test_body(): void
                {
                    throw new \RuntimeException('The body is missing.');
                }

                public function test_slug(): void
                {
                    $this->markTestSkipped('Slugs come later.');
                }
            }
            PHP,
    ]);

    try {
        $run = loggedRun([dirname(__DIR__, 2) . '/vendor/bin/phpunit', '--no-configuration', 'tests/Unit/PostTest.php'], $root);
    } finally {
        removeDirectory($root);
    }

    expect(describeTests($run))->toBe([
        'Tests\Unit\PostTest::test_title with data set "draft" | tests/Unit/PostTest.php | passed',
        'Tests\Unit\PostTest::test_title with data set #0 | tests/Unit/PostTest.php | failed',
        'Tests\Unit\PostTest::test_body | tests/Unit/PostTest.php | failed',
        'Tests\Unit\PostTest::test_slug | tests/Unit/PostTest.php | skipped',
    ])
        ->and(filtered($run, new TestFilterName('Tests\Unit\PostTest', 'test_title')))->toBe([
            'Tests\Unit\PostTest::test_title with data set "draft"',
            'Tests\Unit\PostTest::test_title with data set #0',
        ]);
});

it('reads each test Pest ran as its filter knows it, by the class it prints and the description', function (): void {
    $nexus = dirname(__DIR__, 2);
    $root = temporaryProject([
        // Pest takes the project whose autoloader it runs with for the root of the tests.
        'vendor/autoload.php' => '<?php return require ' . var_export("{$nexus}/vendor/autoload.php", true) . ";\n",
        'vendor/bin/pest' => "<?php\n\n\$_composer_autoload_path = dirname(__DIR__) . '/autoload.php';\n\nrequire " . var_export("{$nexus}/vendor/pestphp/pest/bin/pest", true) . ";\n",
        'phpunit.xml' => "<?xml version=\"1.0\"?>\n<phpunit>\n    <testsuites>\n        <testsuite name=\"Feature\">\n            <directory>tests/Feature</directory>\n        </testsuite>\n    </testsuites>\n</phpunit>\n",
        'tests/Feature/PostTest.php' => <<<'PHP'
            <?php

            it('shows a post', function (int $id): void {
                expect($id)->toBe(1);
            })->with(['draft' => [1], 'published' => [2]]);

            describe('drafts', function (): void {
                it("keeps the author's name", function (): void {
                    expect(true)->toBeTrue();
                });
            });

            it('shows the comments', function (): void {
                expect(true)->toBeTrue();
            })->skip('Comments come later.');
            PHP,
    ]);

    try {
        $run = loggedRun(['vendor/bin/pest'], $root);
    } finally {
        removeDirectory($root);
    }

    expect(describeTests($run))->toBe([
        'Tests\Feature\PostTest::it shows a post with data set "dataset "draft"" | tests/Feature/PostTest.php | passed',
        'Tests\Feature\PostTest::it shows a post with data set "dataset "published"" | tests/Feature/PostTest.php | failed',
        "Tests\\Feature\\PostTest::`drafts` → it keeps the author's name | tests/Feature/PostTest.php | passed",
        'Tests\Feature\PostTest::it shows the comments | tests/Feature/PostTest.php | skipped',
    ])
        ->and(filtered($run, new TestFilterName('Tests\Feature\PostTest', 'it shows a post'), new TestFilterName('Tests\Feature\PostTest', "`drafts` → it keeps the author's name")))->toBe([
            'Tests\Feature\PostTest::it shows a post with data set "dataset "draft""',
            'Tests\Feature\PostTest::it shows a post with data set "dataset "published""',
            "Tests\\Feature\\PostTest::`drafts` → it keeps the author's name",
        ]);
});
