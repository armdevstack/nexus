<?php

declare(strict_types=1);

use Nexus\Coverage\Pest;

it('names the class of a test file as Pest does', function (string $path, string $class): void {
    expect(Pest::className($path))->toBe($class);
})->with([
    'a feature test' => ['tests/Feature/PostTest.php', 'P\Tests\Feature\PostTest'],
    'punctuation in directories' => ['tests/Feature/post_comments/Draft-PostTest.php', 'P\Tests\Feature\postcomments\DraftPostTest'],
    'a dotted file name' => ['tests/Unit/Post.spec.php', 'P\Tests\Unit\Post'],
]);

it('names the method of a test as Pest does', function (array $describing, string $description, string $method): void {
    expect(Pest::methodName(Pest::describe($describing, $description)))->toBe($method);
})->with([
    'words' => [[], 'it shows a post', '__pest_evaluable_it_shows_a_post'],
    'an underscore' => [[], 'it keeps snake_case names', '__pest_evaluable_it_keeps_snake__case_names'],
    'punctuation' => [[], "it shows the author's name", '__pest_evaluable_it_shows_the_author_s_name'],
    'describe blocks' => [['Post', 'drafts'], 'it hides them', '__pest_evaluable__Post__→__drafts__→_it_hides_them'],
]);

it('reads a description back from the method name as far as the name keeps it', function (string $method, string $description): void {
    expect(Pest::description($method))->toBe($description);
})->with([
    'words' => ['__pest_evaluable_it_shows_a_post', 'it shows a post'],
    'an underscore' => ['__pest_evaluable_it_keeps_snake__case_names', 'it keeps snake_case names'],
    'not Pest' => ['test_title', 'test_title'],
]);
