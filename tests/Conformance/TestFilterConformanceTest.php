<?php

declare(strict_types=1);

use Nexus\Coverage\CoveredTest;
use Nexus\Coverage\PestNames;
use Nexus\Coverage\TestFilter;
use Nexus\Coverage\TestFilterName;
use Nexus\Coverage\TestFinder;
use Nexus\Diagnostics\Diagnostics;
use Nexus\Php\PhpFileParser;
use Symfony\Component\Process\Process;

/**
 * @param list<string> $command the test runner and its arguments
 *
 * @return list<string> the tests the runner lists, as it lists them
 */
function listedTests(array $command, string $directory): array
{
    $output = new Process([PHP_BINARY, ...$command, '--list-tests'], $directory)->mustRun()->getOutput();
    preg_match_all('/^ - (.+?)\.?$/m', (string) preg_replace('/\e\[[\d;]*m/', '', $output), $tests);

    return $tests[1];
}

it('runs with PHPUnit the very tests it names, every data set of each, and nothing else', function (): void {
    $root = temporaryDirectory();
    $test = static fn(string $class, string $methods): string => "<?php\n\nnamespace Tests\\Unit;\n\nuse PHPUnit\\Framework\\Attributes\\DataProvider;\nuse PHPUnit\\Framework\\TestCase;\n\nfinal class {$class} extends TestCase\n{\n{$methods}\n}\n";
    $method = static fn(string $name, string $provider = ''): string => "{$provider}    public function {$name}(string \$value = ''): void\n    {\n        \$this->assertTrue(true);\n    }\n";
    writeFiles($root, [
        'tests/Unit/PostTest.php' => $test('PostTest', "    public static function titles(): array\n    {\n        return ['draft' => ['a'], 'with \"quotes\" / a slash' => ['b'], ['c']];\n    }\n\n" . $method('test_title', "    #[DataProvider('titles')]\n") . $method('test_title_long') . $method('test_body')),
        'tests/Unit/TagTest.php' => $test('TagTest', $method('test_body') . $method('test_sort')),
        'tests/Unit/CommentTest.php' => $test('CommentTest', $method('test_body')),
    ]);
    $filter = (string) TestFilter::matching([new TestFilterName('Tests\Unit\PostTest', 'test_title'), new TestFilterName('Tests\Unit\PostTest', 'test_body'), new TestFilterName('Tests\Unit\TagTest', null)]);

    try {
        $listed = listedTests([dirname(__DIR__, 2) . '/vendor/bin/phpunit', '--no-configuration', '--filter', $filter, 'tests/Unit/PostTest.php', 'tests/Unit/TagTest.php', 'tests/Unit/CommentTest.php'], $root);
    } finally {
        removeDirectory($root);
    }

    expect($listed)->toBe([
        'Tests\Unit\PostTest::test_title"draft"',
        'Tests\Unit\PostTest::test_title"with "quotes" / a slash"',
        'Tests\Unit\PostTest::test_title#0',
        'Tests\Unit\PostTest::test_body',
        'Tests\Unit\TagTest::test_body',
        'Tests\Unit\TagTest::test_sort',
    ]);
});

it('runs with Pest the very tests it names by the descriptions their files give, and nothing else', function (): void {
    $nexus = dirname(__DIR__, 2);
    $passes = "function (): void {\n    expect(true)->toBeTrue();\n}";
    $root = temporaryProject([
        // Pest takes the project whose autoloader it runs with for the root of the tests.
        'vendor/autoload.php' => '<?php return require ' . var_export("{$nexus}/vendor/autoload.php", true) . ";\n",
        'vendor/bin/pest' => "<?php\n\n\$_composer_autoload_path = dirname(__DIR__) . '/autoload.php';\n\nrequire " . var_export("{$nexus}/vendor/pestphp/pest/bin/pest", true) . ";\n",
        'phpunit.xml' => "<?xml version=\"1.0\"?>\n<phpunit>\n    <testsuites>\n        <testsuite name=\"Feature\">\n            <directory>tests/Feature</directory>\n        </testsuite>\n    </testsuites>\n</phpunit>\n",
        'tests/Feature/PostTest.php' => "<?php\n\nit('shows a post', {$passes})->with(['draft' => [1], 'published' => [2]]);\n\nit('shows a post title', {$passes});\n\ntest('the author is (shown) | kept', {$passes});\n\ndescribe('drafts', function (): void {\n    it(\"keeps the author's name\", {$passes});\n});\n",
        'tests/Feature/TagTest.php' => "<?php\n\nit(sprintf('sorts %s', 'tags'), {$passes});\n\nit('counts tags', {$passes});\n",
        'tests/Feature/CommentTest.php' => "<?php\n\nit('shows a post', {$passes});\n",
    ]);
    $ids = [
        'P\Tests\Feature\PostTest::__pest_evaluable_it_shows_a_post#dataset "draft"',
        'P\Tests\Feature\PostTest::__pest_evaluable_the_author_is__shown____kept',
        'P\Tests\Feature\PostTest::__pest_evaluable__drafts__→_it_keeps_the_author_s_name',
        'P\Tests\Feature\TagTest::__pest_evaluable_it_sorts_tags',
    ];

    try {
        $tests = new TestFinder(new PestNames(new PhpFileParser()))->find(services()->projectLoader()->load($root), $ids, new Diagnostics()->scope('coverage'));
        $filter = (string) TestFilter::matching(array_values(array_filter(array_map(static fn(CoveredTest $test): ?TestFilterName => $test->filterName, $tests))));
        $listed = listedTests(['vendor/bin/pest', '--filter', $filter], $root);
    } finally {
        removeDirectory($root);
    }

    expect($listed)->toBe([
        'P\Tests\Feature\PostTest::__pest_evaluable_it_shows_a_post"dataset "draft""',
        'P\Tests\Feature\PostTest::__pest_evaluable_it_shows_a_post"dataset "published""',
        'P\Tests\Feature\PostTest::__pest_evaluable_the_author_is__shown____kept',
        'P\Tests\Feature\PostTest::__pest_evaluable__drafts__→_it_keeps_the_author_s_name',
        'P\Tests\Feature\TagTest::__pest_evaluable_it_sorts_tags',
        'P\Tests\Feature\TagTest::__pest_evaluable_it_counts_tags',
    ]);
});
