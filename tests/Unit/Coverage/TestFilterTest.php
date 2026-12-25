<?php

declare(strict_types=1);

use Nexus\Coverage\TestFilter;
use Nexus\Coverage\TestFilterName;

it('matches the given tests with any data set, and every test of the classes to run whole', function (): void {
    $filter = TestFilter::matching([
        new TestFilterName('Tests\Unit\PostTest', 'test_title'),
        new TestFilterName('Tests\Feature\PostTest', 'it shows (a) post | twice'),
        new TestFilterName('Tests\Unit\PostTest', 'test_body'),
        new TestFilterName('Tests\Unit\PostTest', 'test_title'),
        new TestFilterName('Tests\Unit\TagTest', null),
        new TestFilterName('Tests\Unit\TagTest', 'test_sort'),
    ]);
    $matches = static fn(string $name): bool => preg_match((string) $filter, $name) === 1;

    expect($filter)->toBe('/^(?:Tests\\\\Feature\\\\PostTest::(?:it shows \\(a\\) post \\| twice)|Tests\\\\Unit\\\\PostTest::(?:test_body|test_title)|Tests\\\\Unit\\\\TagTest::.*)(?: with data set .*)?$/')
        ->and(array_map($matches, [
            'Tests\Unit\PostTest::test_title',
            'Tests\Unit\PostTest::test_title with data set "draft"',
            'Tests\Unit\PostTest::test_title with data set #0',
            'Tests\Feature\PostTest::it shows (a) post | twice',
            'Tests\Unit\TagTest::test_anything with data set #2',
        ]))->each->toBeTrue()
        ->and(array_map($matches, [
            'Tests\Unit\PostTest::test_title_long',
            'Tests\Unit\PostTest::test_titles with data set #0',
            'Tests\Unit\PostTestCase::test_title',
            'Tests\Feature\PostTest::it shows (a) post',
            'Other\Tests\Unit\PostTest::test_title',
        ]))->each->toBeFalse();
});

it('gives no filter for no test, or for so many that PHP cannot compile the expression', function (): void {
    $many = array_map(static fn(int $index): TestFilterName => new TestFilterName("Tests\\Unit\\Post{$index}Test", str_repeat('test_a_long_name_', 8) . $index), range(1, 20000));

    expect(TestFilter::matching([]))->toBeNull()
        ->and(TestFilter::matching($many))->toBeNull();
});
