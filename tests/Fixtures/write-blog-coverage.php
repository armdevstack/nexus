<?php

declare(strict_types=1);

/*
 * Writes tests/Fixtures/blog/build/coverage-xml, the report `phpunit --coverage-xml` gives for
 * the tests of the blog fixture. The lines each test runs are set here instead of recorded by
 * a coverage driver; php-code-coverage writes the report from them, so it has the real format.
 * The source path in the report is the one a CI runner would have.
 *
 * Run it again whenever the files it names change: php tests/Fixtures/write-blog-coverage.php
 */

use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Data\RawCodeCoverageData;
use SebastianBergmann\CodeCoverage\Driver\Driver;
use SebastianBergmann\CodeCoverage\Filter;
use SebastianBergmann\CodeCoverage\Report\Xml\Facade;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

const SOURCE_ON_CI = '/home/runner/work/blog/blog';

$root = __DIR__ . '/blog';
$routes = ['routes/web.php' => [6, 7]];
$migration = ['database/migrations/2024_01_10_000000_create_posts_table.php' => range(11, 19)];
// Each test that boots the application registers the observer; each that saves a post runs it.
$booting = ['app/Providers/AppServiceProvider.php' => [13]];
$observing = ['app/Observers/PostObserver.php' => [12]];
$publishing = ['app/Services/PostPublisher.php' => [14, 15, 17, 18, 23], ...$migration, ...$booting, ...$observing];

$tests = [
    'P\Tests\Feature\PostTest::__pest_evaluable_it_lists_the_newest_posts_first' => [
        ...$routes,
        ...$migration,
        ...$booting,
        'app/Http/Controllers/PostController.php' => [15, 19],
    ],
    'P\Tests\Feature\PostTest::__pest_evaluable_it_shows_a_post_with_its_comments' => [
        ...$routes,
        ...$migration,
        ...$booting,
        ...$observing,
        'app/Http/Controllers/PostController.php' => [15, 33, 34, 35, 36, 37],
        'app/Repositories/EloquentTagRepository.php' => [14, 19],
    ],
    'Tests\Unit\PostPublisherTest::test_it_files_a_new_post_in_the_inbox' => [
        ...$publishing,
        'app/Models/Post.php' => [16],
    ],
    'Tests\Unit\CommentTest::test_it_shortens_the_body' => ['app/Models/Comment.php' => [9]],
    'Tests\Unit\PostPublisherTest::test_it_keeps_the_status#draft' => $publishing,
    'Tests\Unit\PostPublisherTest::test_it_keeps_the_status#published' => $publishing,
];

$notRun = ['app/Models/AuditLog.php', 'app/Models/BaseModel.php', 'app/Models/Tag.php'];

$filter = new Filter();
$filter->includeFiles(array_map(
    static fn(string $file): string => "{$root}/{$file}",
    [...array_keys(array_merge(...array_values($tests))), ...$notRun],
));

$coverage = new CodeCoverage(new class extends Driver {
    public function name(): string
    {
        return 'fixture';
    }

    public function version(): string
    {
        return '1.0';
    }

    public function nameAndVersion(): string
    {
        return 'fixture 1.0';
    }

    public function start(): void {}

    public function stop(): RawCodeCoverageData
    {
        return RawCodeCoverageData::fromLineCoverage([]);
    }
}, $filter);

foreach ($tests as $test => $files) {
    $lines = [];

    foreach ($files as $file => $numbers) {
        $lines["{$root}/{$file}"] = array_fill_keys($numbers, 1);
    }

    $coverage->append(RawCodeCoverageData::fromLineCoverage($lines), $test);
}

$target = "{$root}/build/coverage-xml";
new Facade()->process($target, $coverage->getReport(), $coverage->getTests());

$index = "{$target}/index.xml";
file_put_contents($index, str_replace('source="' . realpath($root) . '"', 'source="' . SOURCE_ON_CI . '"', (string) file_get_contents($index)));
