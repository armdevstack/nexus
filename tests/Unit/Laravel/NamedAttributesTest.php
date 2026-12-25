<?php

declare(strict_types=1);

use Nexus\Diagnostics\Doubt;
use Nexus\Graph\SourceLocation;
use Nexus\Laravel\NamedAttribute;
use Nexus\Laravel\NamedAttributes;

it('gives the columns no attribute goes to, a JSON path going to its column', function (): void {
    $location = new SourceLocation('app/Models/Post.php', 12);
    $attributes = new NamedAttributes([
        'title' => new NamedAttribute('title', 'App\Models\Post', $location),
        'options->theme' => new NamedAttribute('options->theme', 'App\Models\Post', $location),
    ]);

    expect($attributes->columns())->toBe(['title', 'options'])
        ->and($attributes->unlisted(['title' => 1, 'options' => 2, 'summary' => 3]))->toBe(['summary' => 3]);
});

it('keeps the earlier attributes and the first doubt when it joins later ones', function (): void {
    $earlier = new NamedAttributes(['title' => new NamedAttribute('title', 'App\Models\Post', new SourceLocation('app/Models/Post.php', 12))]);
    $doubt = new Doubt('Later.', new SourceLocation('app/Models/Post.php', 20));
    $later = new NamedAttributes(['title' => new NamedAttribute('title', 'App\Models\Content', new SourceLocation('app/Models/Content.php', 9))], $doubt);

    expect($earlier->followedBy($later)->names['title']->declaredBy)->toBe('App\Models\Post')
        ->and($earlier->followedBy($later)->doubt)->toBe($doubt);
});

it('puts a doubt that may take attributes away before one that only adds', function (): void {
    $adds = new NamedAttributes(doubt: new Doubt('Adds.', new SourceLocation('app/Models/Post.php', 9)));
    $removes = new NamedAttributes(doubt: new Doubt('Replaces.', new SourceLocation('app/Models/Post.php', 14)), mayRemove: true);

    expect($adds->followedBy($removes)->doubt?->reason)->toBe('Replaces.')
        ->and($adds->followedBy($removes)->mayRemove)->toBeTrue()
        ->and($removes->followedBy($adds)->doubt?->reason)->toBe('Replaces.')
        ->and($adds->followedBy($adds)->mayRemove)->toBeFalse();
});
