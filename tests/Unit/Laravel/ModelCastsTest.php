<?php

declare(strict_types=1);

use Nexus\Diagnostics\Doubt;
use Nexus\Graph\SourceLocation;
use Nexus\Laravel\ModelCasts;

it('joins casts as array_merge() does, a later cast replacing an earlier one, readable or not', function (): void {
    $earlier = new ModelCasts(
        ['views' => 'string', 'rating' => 'float', 'status' => 'string'],
        ['views' => ['integer']],
        ['summary' => new SourceLocation('app/Models/Post.php', 9)],
        locations: ['views' => new SourceLocation('app/Models/Post.php', 5), 'rating' => new SourceLocation('app/Models/Post.php', 6)],
    );
    $later = new ModelCasts(
        ['views' => 'integer', 'summary' => 'string'],
        ['views' => ['boolean'], 'title' => ['string']],
        ['status' => new SourceLocation('app/Models/Post.php', 14)],
        locations: ['views' => new SourceLocation('app/Models/Post.php', 12)],
    );

    $joined = $earlier->followedBy($later);

    expect($joined->casts)->toBe(['views' => 'integer', 'rating' => 'float', 'summary' => 'string'])
        ->and($joined->merged)->toBe(['views' => ['integer', 'boolean'], 'title' => ['string']])
        ->and(array_map(strval(...), $joined->unreadable))->toBe(['status' => 'app/Models/Post.php:14'])
        ->and(array_map(strval(...), $joined->locations))->toBe(['views' => 'app/Models/Post.php:12', 'rating' => 'app/Models/Post.php:6'])
        ->and($joined->doubt)->toBeNull();
});

it('keeps the first doubt and its evidence', function (): void {
    $first = new ModelCasts(doubt: new Doubt('First.', new SourceLocation('app/Models/Post.php', 3)));
    $second = new ModelCasts(doubt: new Doubt('Second.', new SourceLocation('app/Models/Post.php', 7)));

    expect(new ModelCasts()->followedBy($second)->doubt)->toBe($second->doubt)
        ->and($first->followedBy($second)->doubt)->toBe($first->doubt);
});

it('lists every cast that may apply to an attribute', function (): void {
    $casts = new ModelCasts(['views' => 'string'], ['views' => ['integer'], 'title' => ['string']]);

    expect($casts->of('views'))->toBe(['string', 'integer'])
        ->and($casts->of('title'))->toBe(['string'])
        ->and($casts->of('summary'))->toBe([]);
});

it('tells why Nexus cannot tell the casts of an attribute', function (): void {
    $unreadable = new ModelCasts(unreadable: ['summary' => new SourceLocation('app/Models/Post.php', 9)]);
    $unseen = new ModelCasts(doubt: new Doubt('Unseen.', new SourceLocation('app/Models/Post.php', 3)));

    expect($unreadable->doubtFor('summary', 'App\Models\Post')?->reason)->toBe('Cannot read the cast App\Models\Post gives summary: Nexus reads a string, a class or an array of those.')
        ->and((string) $unreadable->doubtFor('summary', 'App\Models\Post')?->location)->toBe('app/Models/Post.php:9')
        ->and($unreadable->doubtFor('title', 'App\Models\Post'))->toBeNull()
        ->and($unseen->doubtFor('title', 'App\Models\Post'))->toBe($unseen->doubt);
});

it('lists the names the casts give as their class or their arguments', function (): void {
    $casts = new ModelCasts(
        ['status' => 'App\Enums\Status', 'tags' => 'Illuminate\Database\Eloquent\Casts\AsEnumCollection:App\Enums\Tag', 'price' => 'decimal:2', 'paid' => 'App\Enums\Status'],
        ['total' => ['App\Casts\Money:EUR,cents']],
    );

    expect($casts->names())->toBe(['App\Enums\Status', 'Illuminate\Database\Eloquent\Casts\AsEnumCollection', 'App\Enums\Tag', 'decimal', '2', 'App\Casts\Money', 'EUR', 'cents']);
});

it('says why it cannot tell every cast of a model, casts it cannot see first', function (): void {
    $unreadable = ['summary' => new SourceLocation('app/Models/Post.php', 9), 'status' => new SourceLocation('app/Models/Post.php', 10)];
    $doubt = new Doubt('Cannot see the casts.', new SourceLocation('app/Models/Post.php', 3));

    expect(new ModelCasts(['views' => 'integer'])->anyDoubt('App\Models\Post'))->toBeNull()
        ->and((string) new ModelCasts(unreadable: $unreadable)->anyDoubt('App\Models\Post')?->location)->toBe('app/Models/Post.php:9')
        ->and(new ModelCasts(unreadable: $unreadable, doubt: $doubt)->anyDoubt('App\Models\Post'))->toBe($doubt);
});
