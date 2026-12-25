<?php

declare(strict_types=1);

use Nexus\Graph\SourceLocation;
use Nexus\Impact\CodeChange;
use Nexus\Impact\RenderingChange;
use Nexus\Impact\ViewChange;
use Nexus\Impact\ViewRenderers;
use Nexus\Impact\Views;
use Nexus\Laravel\ViewRender;

it('finds the views that render a changed view in turn, by its name, a start of it, or any name, nearest first', function (): void {
    // PHP keeps a view named as a number, such as errors' 404, under an integer key.
    $views = new Views(new ViewRenderers(), [
        '404' => [new ViewRender('errors.layout', false, 1)],
        'errors.layout' => [new ViewRender('partials.footer', false, 1)],
        'reports.index' => [new ViewRender('partials.', true, 3)],
        'emails.digest' => [new ViewRender('', true, 1, true)],
        'home' => [new ViewRender('404', false, 2), new ViewRender('partials.footer', false, 5)],
    ]);

    expect($views->rendering('partials.footer'))->toBe([
        ['partials.footer'],
        ['partials.footer', 'emails.digest'],
        ['partials.footer', 'errors.layout'],
        ['partials.footer', 'home'],
        ['partials.footer', 'reports.index'],
        ['partials.footer', 'errors.layout', '404'],
    ]);
});

it('turns changed code a component runs into a change in how each view that uses it renders', function (): void {
    $views = new Views(new ViewRenderers(), [
        'layouts.app' => [],
        'posts.index' => [new ViewRender('layouts.app', false, 1)],
        'posts.show' => [new ViewRender('layouts.app', false, 1)],
    ], [
        'layouts.app' => ['App\View\Components\Alert'],
        'posts.index' => ['App\View\Components\Alert', 'App\View\Components\Badge'],
        'posts.show' => [],
    ]);
    $changes = [
        'app\view\components\ALERT' => [
            CodeChange::inMethod('App\View\Components\Alert', 'render', new SourceLocation('app/View/Components/Alert.php', 9)),
            CodeChange::inBody('App\View\Components\Alert', new SourceLocation('app/View/Components/Alert.php', 7)),
        ],
        'App\View\Components\Card' => [CodeChange::inMethod('App\View\Components\Card', 'render', new SourceLocation('app/View/Components/Card.php', 9))],
    ];
    $described = array_map(
        static fn(RenderingChange $change): string => implode(' > ', [...$change->cause, $change->view]) . " at {$change->location}: " . implode(', ', array_map(static fn(array $chain): string => implode(' > ', $chain), $change->rendering)),
        $views->componentChanges($changes),
    );

    expect($described)->toBe([
        'code:App\View\Components\Alert::render > layouts.app at app/View/Components/Alert.php:9: layouts.app, layouts.app > posts.index, layouts.app > posts.show',
        'code:App\View\Components\Alert > layouts.app at app/View/Components/Alert.php:7: layouts.app, layouts.app > posts.index, layouts.app > posts.show',
        'code:App\View\Components\Alert::render > posts.index at app/View/Components/Alert.php:9: posts.index',
        'code:App\View\Components\Alert > posts.index at app/View/Components/Alert.php:7: posts.index',
    ])
        ->and($views->changeOf(new ViewChange('layouts.app', new SourceLocation('resources/views/layouts/app.blade.php', 3)))->cause)->toBe([]);
});
