<?php

declare(strict_types=1);

use Nexus\Laravel\ModelEventClosures;
use Nexus\Php\PhpFileParser;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\NodeFinder;

it('tells the event of a model a call through static, self or parent registers its closures for', function (string $code, ?string $event): void {
    $call = new NodeFinder()->findFirstInstanceOf(new PhpFileParser()->parseCode("<?php\n\n{$code};\n"), StaticCall::class);

    expect($call)->toBeInstanceOf(StaticCall::class)
        ->and(new ModelEventClosures()->keptAs($call))->toBe($event);
})->with([
    'static' => ['static::saving(fn ($post) => $post->fillSlug())', 'saving'],
    'self, with the event named in any case' => ['self::FORCEDELETED(function ($post) {})', 'forceDeleted'],
    'parent, which passes the class being booted on as well' => ['parent::created(fn () => null)', 'created'],
    'a closure held in a variable, which the call still keeps' => ['static::deleted($forget)', 'deleted'],
    'a class named, outside the boot of the model' => ['Post::created(fn () => null)', null],
    'a class held in a variable' => ['$model::saving(fn () => null)', null],
    'a method of a model that is no event' => ['static::observe(PostObserver::class)', null],
    'a method named at runtime' => ['static::{$event}(fn () => null)', null],
]);
