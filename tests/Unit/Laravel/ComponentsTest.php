<?php

declare(strict_types=1);

use Nexus\Diagnostics\Diagnostics;
use Nexus\Graph\SourceLocation;
use Nexus\Laravel\AnonymousComponentPath;
use Nexus\Laravel\BladeComponent;
use Nexus\Laravel\BladeComponentScope;
use Nexus\Laravel\ComponentDefinition;
use Nexus\Php\ClassIndex;

/**
 * @return ClassIndex a project with Blade component classes and Livewire components, in the
 *                    namespaces Laravel and Livewire 3 and 2 look in
 */
function componentClasses(): ClassIndex
{
    $class = static fn(string $namespace, string $name): string => "<?php\n\nnamespace {$namespace};\n\nclass {$name}\n{\n    public function render() {}\n}\n";
    $root = temporaryProject([
        'app/View/Components/Alert.php' => $class('App\View\Components', 'Alert'),
        'app/View/Components/Forms/DatePicker.php' => $class('App\View\Components\Forms', 'DatePicker'),
        'app/View/Components/Card/Card.php' => $class('App\View\Components\Card', 'Card'),
        'app/Livewire/Posts/CreateForm.php' => $class('App\Livewire\Posts', 'CreateForm'),
        'app/Livewire/Comments/Index.php' => $class('App\Livewire\Comments', 'Index'),
        'app/Http/Livewire/Counter.php' => $class('App\Http\Livewire', 'Counter'),
    ]);

    try {
        $project = services()->projectLoader()->load($root);

        return services()->classIndexer()->index($project, new Diagnostics()->scope('classes'));
    } finally {
        removeDirectory($root);
    }
}

it('finds what a component tag stands for, as Blade does', function (string $component, ?string $expected): void {
    $views = array_fill_keys(['components.alert', 'components.button', 'components.modal.index', 'components.tabs.tabs', 'mail::components.panel', 'mail::button'], true);
    $definition = services()->bladeComponents()->definition(new BladeComponent($component, 1), new BladeComponentScope('App\\', componentClasses(), $views));
    $describe = static fn(?ComponentDefinition $definition): ?string => match (true) {
        $definition === null => null,
        $definition->class !== null => "class {$definition->class}",
        default => "view {$definition->view}",
    };

    expect($describe($definition))->toBe($expected);
})->with([
    'a class before an anonymous view' => ['alert', 'class App\View\Components\Alert'],
    'a class in a directory, in studly case' => ['forms.date-picker', 'class App\View\Components\Forms\DatePicker'],
    'a class named as its directory' => ['card', 'class App\View\Components\Card\Card'],
    'an anonymous view' => ['button', 'view components.button'],
    'the index of a directory' => ['modal', 'view components.modal.index'],
    'the view named as its directory' => ['tabs', 'view components.tabs.tabs'],
    'a view of a namespace' => ['mail::panel', 'view mail::components.panel'],
    'a mail component' => ['mail::button', 'view mail::button'],
    'a mail component outside the project' => ['mail::message', 'view mail::message'],
    'a component a package registers' => ['heroicon-o-check', null],
]);

it('takes a component named by its class for that class', function (string $class, ?string $expected): void {
    $definition = services()->bladeComponents()->definition(new BladeComponent($class, 1, isClass: true), new BladeComponentScope('App\\', componentClasses(), []));

    expect($definition?->class)->toBe($expected);
})->with([
    'a class of the project' => ['App\View\Components\Alert', 'App\View\Components\Alert'],
    'written with a leading backslash' => ['\App\View\Components\Forms\DatePicker', 'App\View\Components\Forms\DatePicker'],
    'a class outside the project' => ['Illuminate\View\AnonymousComponent', null],
]);

it('finds an anonymous component in the directories the project registers, after its components', function (string $component, ?string $expected): void {
    $views = array_fill_keys(['components.notice', 'blade.notice', 'blade.button', 'blade.modal.index', 'ui.inputs.select.select', 'ui.badge'], true);
    $paths = [
        new AnonymousComponentPath('resources/views/blade', null, new SourceLocation('app/Providers/BladeServiceProvider.php', 23)),
        new AnonymousComponentPath('resources/views/ui', 'ui', new SourceLocation('app/Providers/BladeServiceProvider.php', 24)),
    ];

    expect(services()->bladeComponents()->definition(new BladeComponent($component, 1), new BladeComponentScope('App\\', componentClasses(), $views, $paths))?->view)->toBe($expected);
})->with([
    'a view under components first' => ['notice', 'components.notice'],
    'a view in a directory' => ['button', 'blade.button'],
    'the index of a directory in it' => ['modal', 'blade.modal.index'],
    'a view in a prefixed directory, by its prefix' => ['ui::inputs.select', 'ui.inputs.select.select'],
    'a view in a prefixed directory, without it' => ['badge', 'ui.badge'],
    'a component of another namespace' => ['admin::badge', null],
]);

it('finds the class of a Livewire component by its name', function (string $name, ?string $expected): void {
    expect(services()->livewireComponents()->classOf($name, 'App\\', componentClasses()))->toBe($expected);
})->with([
    'parts in studly case' => ['posts.create-form', 'App\Livewire\Posts\CreateForm'],
    'the index of a directory' => ['comments', 'App\Livewire\Comments\Index'],
    'the namespace of Livewire 2' => ['counter', 'App\Http\Livewire\Counter'],
    'a component outside the project' => ['filament.notifications', null],
]);

it('names the view of a Livewire component without render()', function (): void {
    expect(services()->livewireComponents()->defaultView('posts.create-form'))->toBe('livewire.posts.create-form');
});
