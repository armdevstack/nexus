<?php

declare(strict_types=1);

use Illuminate\Support\Str;
use Nexus\Laravel\Naming;

it('guesses the table of a model the way Eloquent does', function (string $class, string $table): void {
    expect(new Naming()->tableForModel($class))->toBe($table);
})->with([
    ['App\Models\User', 'users'],
    ['App\Models\UserProfile', 'user_profiles'],
    ['App\Models\Person', 'people'],
    ['App\Models\Category', 'categories'],
    ['App\Models\Child', 'children'],
    ['App\Models\Sheep', 'sheep'],
    ['App\Models\Equipment', 'equipment'],
    ['App\Models\OAuthClient', 'o_auth_clients'],
    ['Domain\Billing\Models\InvoiceLine', 'invoice_lines'],
]);

it('guesses the singular table of a pivot model', function (): void {
    expect(new Naming()->tableForModel('App\Models\PostTag', isPivot: true))->toBe('post_tag');
});

it('guesses the table a foreign key column points to', function (string $column, string $table): void {
    expect(new Naming()->tableForForeignKey($column))->toBe($table);
})->with([
    ['user_id', 'users'],
    ['category_id', 'categories'],
    ['parent_post_id', 'parent_posts'],
]);

it('builds the foreign key column of a model', function (): void {
    expect(new Naming()->foreignKeyForModel('App\Models\BlogPost'))->toBe('blog_post_id');
});

it('writes a name in studly and camel case as Str does', function (string $name): void {
    $naming = new Naming();

    expect([$naming->studly($name), $naming->camel($name)])->toBe([Str::studly($name), Str::camel($name)])
        ->and($naming->studly('published_at'))->toBe('PublishedAt');
})->with([
    'a snake case column' => ['published_at'],
    'one word' => ['title'],
    'kebab case and spaces' => ['first-name last  name'],
    'doubled and trailing underscores' => ['meta__data_'],
    'an upper case word' => ['ISBN'],
    'a word with a digit' => ['line2_total'],
    'letters outside ASCII' => ['été_prix'],
    'nothing but separators' => ['_-_'],
]);
