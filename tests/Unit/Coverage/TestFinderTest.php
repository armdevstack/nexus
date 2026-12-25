<?php

declare(strict_types=1);

use Nexus\Coverage\CoveredTest;
use Nexus\Coverage\PestNames;
use Nexus\Coverage\TestFinder;
use Nexus\Diagnostics\Diagnostic;
use Nexus\Diagnostics\Diagnostics;
use Nexus\Php\PhpFileParser;
use Nexus\Project\ProjectLoader;

/**
 * @param list<string> $ids
 *
 * @return array<string, array{string, string|null}> id => name and file
 */
function findTests(string $root, array $ids, Diagnostics $diagnostics = new Diagnostics()): array
{
    $tests = new TestFinder(new PestNames(new PhpFileParser()))->find(new ProjectLoader()->load($root), $ids, $diagnostics->scope('coverage'));

    return array_map(static fn(CoveredTest $test): array => [$test->name, $test->file], $tests);
}

it('names Pest tests by the descriptions their file gives, inside describe blocks too', function (): void {
    $root = temporaryProject([
        'tests/Feature/Posts/post_comments/CommentTest.php' => <<<'PHP'
            <?php

            use App\Models\Comment;

            describe(Comment::class, function () {
                describe('drafts', function () {
                    it("keeps the author's name", function () {})->with(['one']);
                });

                test('counts snake_case words', function () {});
            });
            PHP,
    ]);
    $class = 'P\Tests\Feature\Posts\postcomments\CommentTest';
    $drafts = "{$class}::__pest_evaluable__App_Models_Comment__→__drafts__→_it_keeps_the_author_s_name#dataset \"one\" (attempt 2 of 3)";
    $words = "{$class}::__pest_evaluable__App_Models_Comment__→_counts_snake__case_words";

    try {
        expect(findTests($root, [$drafts, $words]))->toBe([
            $drafts => ['`App\Models\Comment` → `drafts` → it keeps the author\'s name#dataset "one" (attempt 2 of 3)', 'tests/Feature/Posts/post_comments/CommentTest.php'],
            $words => ['`App\Models\Comment` → counts snake_case words', 'tests/Feature/Posts/post_comments/CommentTest.php'],
        ]);
    } finally {
        removeDirectory($root);
    }
});

it('finds a Pest file that declares its own namespace by the autoload-dev namespaces', function (): void {
    $root = temporaryProject([
        'composer.json' => json_encode(['require' => ['laravel/framework' => '^13.0'], 'autoload-dev' => ['psr-4' => ['Tests\\' => 'tests/']]], JSON_THROW_ON_ERROR),
        'tests/Unit/TagTest.php' => "<?php\n\nnamespace Tests\\Unit;\n\nit('sorts tags', function () {});\n",
    ]);

    try {
        expect(findTests($root, ['Tests\Unit\TagTest::__pest_evaluable_it_sorts_tags']))
            ->toBe(['Tests\Unit\TagTest::__pest_evaluable_it_sorts_tags' => ['it sorts tags', 'tests/Unit/TagTest.php']]);
    } finally {
        removeDirectory($root);
    }
});

it('falls back to the name in the report when a test file cannot be read', function (): void {
    $root = temporaryProject(['tests/Unit/TagTest.php' => "<?php\n\nit('sorts tags', function () {\n"]);
    $diagnostics = new Diagnostics();

    try {
        expect(findTests($root, ['P\Tests\Unit\TagTest::__pest_evaluable_it_sorts_tags', 'P\Tests\Unit\GoneTest::__pest_evaluable_it_runs', '/home/runner/work/blog/tests/cli/version.phpt', 'Tests\Unit\GoneTest::test_it_runs'], $diagnostics))->toBe([
            '/home/runner/work/blog/tests/cli/version.phpt' => ['version.phpt', null],
            'P\Tests\Unit\GoneTest::__pest_evaluable_it_runs' => ['it runs', null],
            'P\Tests\Unit\TagTest::__pest_evaluable_it_sorts_tags' => ['it sorts tags', 'tests/Unit/TagTest.php'],
            'Tests\Unit\GoneTest::test_it_runs' => ['test_it_runs', null],
        ])
            ->and(array_map(static fn(Diagnostic $diagnostic): string => "{$diagnostic->location?->file}: {$diagnostic->message}", $diagnostics->all()))->toBe([
                'tests/Unit/TagTest.php: PHP syntax error: Syntax error, unexpected EOF; the names of its tests come from the coverage report.',
            ]);
    } finally {
        removeDirectory($root);
    }
});

it('tells how the filter of the test runner knows each test: Pest by the class it prints and the description the file gives', function (): void {
    $root = temporaryProject([
        'composer.json' => json_encode(['require' => ['laravel/framework' => '^13.0'], 'autoload-dev' => ['psr-4' => ['Tests\\' => 'tests/']]], JSON_THROW_ON_ERROR),
        'tests/Feature/HTTP/PostTest.php' => "<?php\n\ndescribe('drafts', function () {\n    it(\"keeps the author's name\", function () {})->with(['one']);\n});\n\nit(sprintf('runs %s', 'twice'), function () {});\n",
        'tests/Unit/TagTest.php' => "<?php\n\nnamespace Tests\\Unit;\n\nuse PHPUnit\\Framework\\TestCase;\n\nfinal class TagTest extends TestCase\n{\n    public function test_it_sorts(): void {}\n}\n",
    ]);
    $pest = 'P\Tests\Feature\HTTP\PostTest';
    $ids = [
        "{$pest}::__pest_evaluable__drafts__→_it_keeps_the_author_s_name#dataset \"one\"",
        "{$pest}::__pest_evaluable_it_runs_twice",
        'Tests\Unit\TagTest::test_it_sorts#2',
        '/home/runner/work/blog/tests/cli/version.phpt',
    ];

    try {
        $tests = new TestFinder(new PestNames(new PhpFileParser()))->find(new ProjectLoader()->load($root), $ids, new Diagnostics()->scope('coverage'));

        // Pest prints the class without its first `P\`, not the one of `HTTP\`.
        expect(array_map(static fn(CoveredTest $test): ?array => $test->filterName === null ? null : [$test->filterName->class, $test->filterName->method], $tests))->toBe([
            '/home/runner/work/blog/tests/cli/version.phpt' => null,
            $ids[0] => ['Tests\Feature\HTTP\PostTest', '`drafts` → it keeps the author\'s name'],
            $ids[1] => ['Tests\Feature\HTTP\PostTest', null],
            $ids[2] => ['Tests\Unit\TagTest', 'test_it_sorts'],
        ]);
    } finally {
        removeDirectory($root);
    }
});
