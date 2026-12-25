<?php

declare(strict_types=1);

use Nexus\Coverage\CoveredTest;
use Nexus\Coverage\TestCoverage;
use Nexus\Coverage\UnreadableCoverage;
use Nexus\Diagnostics\Diagnostic;
use Nexus\Diagnostics\Diagnostics;
use Nexus\Project\ProjectLoader;

const BLOG_REPORT = 'build/coverage-xml';

function readCoverage(string $root, string $report, Diagnostics $diagnostics = new Diagnostics()): TestCoverage
{
    return services()->coverageReport()->read(new ProjectLoader()->load($root), "{$root}/{$report}", $diagnostics->scope('coverage'));
}

/**
 * @param list<CoveredTest> $tests
 *
 * @return list<string>
 */
function testNames(array $tests): array
{
    return array_map(static fn(CoveredTest $test): string => $test->name, $tests);
}

/**
 * @param array<string, string> $files the report, by path in the report directory
 */
function reportProject(array $files): string
{
    $root = temporaryProject(['app/Models/Post.php' => "<?php\n\nnamespace App\\Models;\n\nclass Post {}\n"]);
    writeFiles($root, array_combine(array_map(static fn(string $path): string => "coverage/{$path}", array_keys($files)), $files));

    return $root;
}

function coverageIndex(string $source, string $tests = '', string $files = ''): string
{
    return <<<XML
        <?xml version="1.0"?>
        <phpunit xmlns="https://schema.phpunit.de/coverage/1.0">
          <project source="{$source}">
            <tests>{$tests}</tests>
            <directory name="/">{$files}</directory>
          </project>
        </phpunit>
        XML;
}

it('names each test the report lists, with its file and the name a person reads', function (): void {
    $tests = readCoverage(fixturePath('blog'), BLOG_REPORT)->tests;

    expect(array_map(static fn(CoveredTest $test): array => [$test->name, $test->file], array_values($tests)))->toBe([
        ['it lists the newest posts first', 'tests/Feature/PostTest.php'],
        ['it shows a post with its comments', 'tests/Feature/PostTest.php'],
        ['test_it_shortens_the_body', 'tests/Unit/CommentTest.php'],
        ['test_it_files_a_new_post_in_the_inbox', 'tests/Unit/PostPublisherTest.php'],
        ['test_it_keeps_the_status#draft', 'tests/Unit/PostPublisherTest.php'],
        ['test_it_keeps_the_status#published', 'tests/Unit/PostPublisherTest.php'],
    ]);
});

it('says which tests ran each method, class and file of a report written on a CI runner', function (): void {
    $diagnostics = new Diagnostics();
    $coverage = readCoverage(fixturePath('blog'), BLOG_REPORT, $diagnostics);
    $controller = 'App\Http\Controllers\PostController';

    expect(testNames($coverage->testsRunningMethod($controller, 'show')))->toBe(['it shows a post with its comments'])
        ->and(testNames($coverage->testsRunningMethod(strtolower($controller), 'INDEX')))->toBe(['it lists the newest posts first'])
        ->and($coverage->testsRunningMethod($controller, 'store'))->toBe([])
        ->and(testNames($coverage->testsRunningClass($controller)))->toBe(['it lists the newest posts first', 'it shows a post with its comments'])
        ->and(testNames($coverage->testsRunningMethod('App\Services\PostPublisher', 'inbox')))->toBe([
            'test_it_files_a_new_post_in_the_inbox',
            'test_it_keeps_the_status#draft',
            'test_it_keeps_the_status#published',
        ])
        ->and(testNames($coverage->testsRunningFile('routes/web.php')))->toBe(['it lists the newest posts first', 'it shows a post with its comments'])
        ->and($coverage->testsRunningFile('database/migrations/2024_01_10_000000_create_posts_table.php'))->toHaveCount(5)
        ->and($coverage->covers('app/Models/Post.php'))->toBeTrue()
        ->and($coverage->covers('app/Models/Category.php'))->toBeFalse()
        ->and($diagnostics->all())->toBe([]);
});

it('finds the source of a report in the project by its last directories', function (string $source): void {
    $root = reportProject([
        'index.xml' => coverageIndex($source, files: '<directory name="Models"><file name="Post.php" href="Models/Post.php.xml"/></directory>'),
        'Models/Post.php.xml' => '<?xml version="1.0"?><phpunit xmlns="https://schema.phpunit.de/coverage/1.0"><file name="Post.php"/></phpunit>',
    ]);

    try {
        expect(readCoverage($root, 'coverage')->covers('app/Models/Post.php'))->toBeTrue();
    } finally {
        removeDirectory($root);
    }
})->with([
    'from a CI runner' => '/home/runner/work/blog/blog/app',
    'from Windows' => 'D:\a\blog\blog\app',
]);

it('refuses a directory that holds no report, or a report of no file in the project', function (array $files, string $problem): void {
    $root = reportProject($files);

    try {
        expect(static fn(): TestCoverage => readCoverage($root, 'coverage'))->toThrow(UnreadableCoverage::class, $problem);
    } finally {
        removeDirectory($root);
    }
})->with([
    'no index' => [['README.md' => "# Coverage\n"], 'holds no index.xml. Write the report with phpunit --coverage-xml=<directory>'],
    'another format' => [['index.xml' => '<?xml version="1.0"?><coverage generated="1"/>'], 'is not a PHPUnit XML coverage report: its root element is not in the https://schema.phpunit.de/coverage/1.0 namespace.'],
    'broken XML' => [['index.xml' => '<?xml version="1.0"?><phpunit xmlns="https://schema.phpunit.de/coverage/1.0"><project>'], 'is not a PHPUnit XML coverage report:'],
    'no source' => [['index.xml' => '<?xml version="1.0"?><phpunit xmlns="https://schema.phpunit.de/coverage/1.0"/>'], 'it names no source directory.'],
    'other files' => [['index.xml' => coverageIndex('/ci/shop', files: '<file name="Order.php" href="Order.php.xml"/>')], 'None of the files the coverage report names, under /ci/shop, is in this project.'],
]);

it('refuses a report that names an external entity, without reading it', function (): void {
    $outside = temporaryDirectory();
    file_put_contents("{$outside}/secret.txt", 'the secret');
    $root = reportProject([
        'index.xml' => str_replace('<?xml version="1.0"?>', "<?xml version=\"1.0\"?>\n<!DOCTYPE phpunit [<!ENTITY secret SYSTEM \"file://{$outside}/secret.txt\">]>", coverageIndex(
            '/ci/blog',
            '<test name="Tests\Unit\PostTest::test_&secret;"/>',
        )),
    ]);

    try {
        expect(static fn(): TestCoverage => readCoverage($root, 'coverage'))
            ->toThrow(static function (UnreadableCoverage $unreadable): void {
                expect($unreadable->getMessage())->toEndWith("is not a PHPUnit XML coverage report: Attribute references external entity 'secret'.")
                    ->not->toContain('the secret');
            });
    } finally {
        removeDirectory($root);
        removeDirectory($outside);
    }
});

it('reads no file report outside the report directory', function (): void {
    $outside = temporaryDirectory();
    file_put_contents("{$outside}/Post.php.xml", '<?xml version="1.0"?><phpunit xmlns="https://schema.phpunit.de/coverage/1.0"><file name="Post.php"/></phpunit>');
    $href = '../../' . basename($outside) . '/Post.php.xml';
    $root = reportProject([
        'index.xml' => coverageIndex('/ci/blog', files: "<directory name=\"app\"><directory name=\"Models\"><file name=\"Post.php\" href=\"{$href}\"/></directory></directory>"),
    ]);

    try {
        $diagnostics = new Diagnostics();
        $coverage = readCoverage($root, 'coverage', $diagnostics);

        expect($coverage->covers('app/Models/Post.php'))->toBeFalse()
            ->and(array_map(static fn(Diagnostic $diagnostic): string => $diagnostic->message, $diagnostics->all()))->toBe([
                "The coverage report of app/Models/Post.php ({$href}) is missing, unreadable or outside the report directory.",
            ]);
    } finally {
        removeDirectory($root);
        removeDirectory($outside);
    }
});

it('notes the files the report covers that the project no longer holds', function (): void {
    $file = static fn(string $name): string => "<?xml version=\"1.0\"?><phpunit xmlns=\"https://schema.phpunit.de/coverage/1.0\"><file name=\"{$name}\"/></phpunit>";
    $root = reportProject([
        'index.xml' => coverageIndex('/ci/blog/app', files: '<directory name="Models"><file name="Post.php" href="Models/Post.php.xml"/><file name="Draft.php" href="Models/Draft.php.xml"/></directory>'),
        'Models/Post.php.xml' => $file('Post.php'),
        'Models/Draft.php.xml' => $file('Draft.php'),
    ]);

    try {
        $diagnostics = new Diagnostics();
        readCoverage($root, 'coverage', $diagnostics);

        expect(array_map(static fn(Diagnostic $diagnostic): string => $diagnostic->message, $diagnostics->all()))->toBe([
            '1 of the files the coverage report covers are not in the project: the report is older than the code, or from another project.',
        ]);
    } finally {
        removeDirectory($root);
    }
});

it('gives one warning for every file report it cannot read', function (): void {
    $root = reportProject([
        'index.xml' => coverageIndex('/ci/blog/app', files: '<directory name="Models"><file name="Post.php" href="Models/Post.php.xml"/><file name="Tag.php" href="Models/Tag.php.xml"/><file name="Draft.php" href="Models/Draft.php.xml"/></directory>'),
        'Models/Post.php.xml' => '<?xml version="1.0"?><phpunit xmlns="https://schema.phpunit.de/coverage/1.0"><file name="Post.php"/></phpunit>',
        'Models/Tag.php.xml' => '<?xml version="1.0"?><phpunit xmlns="https://schema.phpunit.de/coverage/1.0"><file',
    ]);

    try {
        $diagnostics = new Diagnostics();
        $coverage = readCoverage($root, 'coverage', $diagnostics);

        expect($coverage->covers('app/Models/Post.php'))->toBeTrue()
            ->and($coverage->covers('app/Models/Category.php'))->toBeFalse()
            ->and($diagnostics->all())->toHaveCount(1)
            ->and($diagnostics->all()[0]->message)
            ->toStartWith('2 file reports of the coverage report cannot be read, so their files count as not covered. The first: ')
            ->toEndWith("/coverage/Models/Tag.php.xml is not a PHPUnit XML coverage report: Couldn't find end of Start Tag file.");
    } finally {
        removeDirectory($root);
    }
});

it('reads a report path as a file path, never decoding it as a URI', function (): void {
    $file = static fn(string $test): string => "<?xml version=\"1.0\"?><phpunit xmlns=\"https://schema.phpunit.de/coverage/1.0\"><file name=\"Post.php\"><coverage><line nr=\"5\"><covered by=\"{$test}\"/></line></coverage></file></phpunit>";
    $root = reportProject([
        'index.xml' => coverageIndex('/ci/blog/app', files: '<directory name="Models"><file name="Post.php" href="..%2Foutside.xml"/></directory>'),
        '..%2Foutside.xml' => $file('Tests\Unit\PostTest::test_inside'),
    ]);
    file_put_contents("{$root}/outside.xml", $file('Tests\Unit\PostTest::test_outside'));
    rename("{$root}/coverage", "{$root}/coverage%20report");

    try {
        expect(array_keys(readCoverage($root, 'coverage%20report')->tests))->toBe(['Tests\Unit\PostTest::test_inside']);
    } finally {
        removeDirectory($root);
    }
});

it('counts a file report that is a directory as unreadable', function (): void {
    $root = reportProject([
        'index.xml' => coverageIndex('/ci/blog/app', files: '<directory name="Models"><file name="Post.php" href="Models"/></directory>'),
        'Models/.keep' => '',
    ]);

    try {
        $diagnostics = new Diagnostics();

        expect(readCoverage($root, 'coverage', $diagnostics)->covers('app/Models/Post.php'))->toBeFalse()
            ->and(array_map(static fn(Diagnostic $diagnostic): string => $diagnostic->message, $diagnostics->all()))->toBe([
                'The coverage report of app/Models/Post.php (Models) is missing, unreadable or outside the report directory.',
            ]);
    } finally {
        removeDirectory($root);
    }
});
