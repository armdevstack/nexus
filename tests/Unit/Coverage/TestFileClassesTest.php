<?php

declare(strict_types=1);

use Nexus\Coverage\TestFileClasses;
use Nexus\Coverage\TestFilterName;
use Nexus\Php\PhpFileParser;
use Nexus\Project\ProjectLoader;

it('reads the classes a test file declares, or the one Pest declares for a file of its calls, to run each whole', function (): void {
    $root = temporaryProject([
        'tests/Unit/TagTest.php' => "<?php\n\nnamespace Tests\\Unit;\n\nuse PHPUnit\\Framework\\TestCase;\n\nfinal class TagTest extends TestCase\n{\n    public function test_it_sorts(): void\n    {\n        new class {};\n    }\n}\n\nfinal class TagSortingTest extends TestCase {}\n",
        'tests/Feature/HTTP/PostTest.php' => "<?php\n\nit('shows a post', function () {});\n",
        'tests/Feature/BrokenTest.php' => "<?php\n\nit('breaks', function () {\n",
    ]);
    $classes = static fn(string $path): ?array => array_map(
        static fn(TestFilterName $name): array => [$name->class, $name->method],
        new TestFileClasses(new PhpFileParser())->in(new ProjectLoader()->load($root), $path) ?? [],
    );

    try {
        expect($classes('tests/Unit/TagTest.php'))->toBe([['Tests\Unit\TagTest', null], ['Tests\Unit\TagSortingTest', null]])
            ->and($classes('tests/Feature/HTTP/PostTest.php'))->toBe([['Tests\Feature\HTTP\PostTest', null]])
            ->and(new TestFileClasses(new PhpFileParser())->in(new ProjectLoader()->load($root), 'tests/Feature/BrokenTest.php'))->toBeNull()
            ->and(new TestFileClasses(new PhpFileParser())->in(new ProjectLoader()->load($root), 'tests/Feature/GoneTest.php'))->toBeNull();
    } finally {
        removeDirectory($root);
    }
});
