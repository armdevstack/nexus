<?php

declare(strict_types=1);

use Nexus\Laravel\BladeComponent;
use Nexus\Laravel\BladeView;
use Nexus\Laravel\LivewireComponent;
use Nexus\Laravel\ViewNames;
use Nexus\Laravel\ViewRender;

/**
 * @return array{views: list<string>, components: list<string>, livewire: list<string>, unread: list<int>}
 */
function bladeReferencesIn(string $blade): array
{
    return describeBladeView(services()->bladeReferences()->in($blade));
}

/**
 * Each view as "name:line", with "*" after a name that is only the start of the name rendered
 * and "?" after one of the views the code chooses from; each component as "name:line".
 *
 * @return array{views: list<string>, components: list<string>, livewire: list<string>, unread: list<int>}
 */
function describeBladeView(BladeView $view): array
{
    return [
        'views' => array_map(static fn(ViewRender $render): string => $render->name . ($render->isPrefix ? '*' : '') . ($render->isOneOf ? '?' : '') . ":{$render->line}", $view->views),
        'components' => array_map(static fn(BladeComponent $component): string => $component->written() . ":{$component->line}", $view->components),
        'livewire' => array_map(static fn(LivewireComponent $component): string => "{$component->name}:{$component->line}", $view->livewire),
        'unread' => $view->unread,
    ];
}

it('finds the views the directives of a Blade view render', function (string $blade, array $views): void {
    expect(bladeReferencesIn($blade)['views'])->toBe($views);
})->with([
    'a layout and includes' => ["@extends('layouts.app')\n\n@section('content')\n    @include('posts.card', ['post' => \$post])\n    @include ('posts/footer')\n@endsection", ['layouts.app:1', 'posts.card:4', 'posts.footer:5']],
    'conditional includes' => ["@includeIf('posts.ads')\n@includeWhen(\$post->draft, 'posts.draft')\n@includeUnless(\$post->draft, 'posts.published', ['post' => \$post])\n@includeIsolated('posts.meta')", ['posts.ads:1', 'posts.draft:2', 'posts.published:3', 'posts.meta:4']],
    'the first view that exists' => ["@includeFirst(['custom.header', 'header'])\n@extendsFirst(['custom.layout', 'layouts.app'])", ['custom.header?:1', 'header?:1', 'custom.layout?:2', 'layouts.app?:2']],
    'a view per item, and for none' => ["@each('posts.item', \$posts, 'post', 'posts.none')\n@each('posts.item', \$posts, 'post', 'raw|No posts')", ['posts.item:1', 'posts.none:1', 'posts.item:2']],
    'a component view' => ["@component('mail::message')\nHello\n@endcomponent", ['mail::message:1']],
    'a name built at runtime' => ["@include('themes.' . \$theme . '.header')\n@include(\$view)", ['themes.*:1', '*:2']],
    'parentheses inside strings' => ["@include('posts.card', ['title' => 'Read (more)', 'note' => \"a) \\\")\"])\n@include('posts.footer')", ['posts.card:1', 'posts.footer:2']],
    'a component chosen at runtime' => ['<x-dynamic-component :component="$type" class="mt-4" />', ['*?:1']],
    'the first component view that exists' => ["@componentFirst(['custom.alert', 'alert'])
Hello
@endcomponent", ['custom.alert?:1', 'alert?:1']],
    'a Livewire component chosen at runtime' => ["<livewire:dynamic-component :is=\"\$current\" />\n<livewire:is :component=\"\$current\" />", ['*?:1', '*?:2']],
]);

it('finds the components of the tags of a Blade view, and its Livewire components', function (): void {
    $blade = "<x-layout>\n    <x-slot:title>Posts</x-slot>\n    <x-slot name=\"footer\">Footer</x-slot>\n    <x-forms.input name=\"title\" />\n    <x:alert type=\"error\" />\n    <x-mail::button :url=\"\$url\">Open</x-mail::button>\n    <livewire:posts.create-form :post=\"\$post\" />\n    @livewire('posts.comments', ['post' => \$post])\n    @livewire(\$component)\n    <livewire:styles />\n    @component(App\\View\\Components\\Card::class, 'card')\n    @endcomponent\n    @component('App\\View\\Components\\Badge')\n    @endcomponent\n</x-layout>";

    expect(bladeReferencesIn($blade))->toBe([
        'views' => ['*?:9'],
        'components' => ['<x-layout>:1', '<x-forms.input>:4', '<x-alert>:5', '<x-mail::button>:6', '@component(App\View\Components\Card):11', '@component(App\View\Components\Badge):13'],
        'livewire' => ['posts.create-form:7', 'posts.comments:8'],
        'unread' => [],
    ]);
});

it('leaves out comments, verbatim blocks, escaped directives and words with an at sign', function (): void {
    $blade = "{{-- @include('posts.old') --}}\n@verbatim\n    @include('posts.raw') <x-alert />\n@endverbatim\n@@include('posts.escaped')\nmail@include('posts.word')\n@include('posts.kept')";

    expect(bladeReferencesIn($blade))->toBe(['views' => ['posts.kept:7'], 'components' => [], 'livewire' => [], 'unread' => []]);
});

it('reads the PHP of its blocks and echoes for the views it renders, and no directive or tag in a block', function (): void {
    $blade = implode("\n", [
        '@php',
        "    // @include('posts.old') <x-alert />",
        "    echo view('posts.card')->render();",
        '@endphp',
        "{!! view('partials.share', ['post' => \$post])->render() !!}",
        "<p>{{ \$post->title }} {{ view('posts.byline') }}</p>",
        "@{{ view('posts.escaped') }}",
        "@verbatim {{ view('posts.raw') }} @endverbatim",
        "@php echo view('posts.broken' @endphp",
        "@php \$tag = '<x-badge />'; @endphp",
        "{{ __('Preview the text') }}",
        // After the last block: Blade takes a @php(...) before an @endphp as the start of a block.
        "@php(\$summary = view('posts.summary'))",
    ]);

    expect(bladeReferencesIn($blade))->toBe([
        'views' => ['posts.card:3', 'partials.share:5', 'posts.byline:6', 'posts.summary:12'],
        'components' => [],
        'livewire' => [],
        'unread' => [9],
    ]);
});

it('takes a @php(...) before an @endphp as the start of a block, as Blade does', function (): void {
    expect(bladeReferencesIn("@php(\$a = 1)\n@include('posts.card')\n@php \$b = 2; @endphp\n@include('posts.kept')"))->toBe([
        'views' => ['posts.kept:4'],
        'components' => [],
        'livewire' => [],
        'unread' => [],
    ]);
});

it('ends the arguments of a directive where their PHP balances, as Blade does', function (): void {
    $blade = implode("\n", [
        "@include('posts.card', [",
        "    // The author's (and the editor's) name",
        "    'title' => \$post->title(),",
        "    'note' => 'A (note)',",
        '])',
        "@include('posts.footer')",
    ]);

    expect(bladeReferencesIn($blade))->toBe(['views' => ['posts.card:1', 'posts.footer:6'], 'components' => [], 'livewire' => [], 'unread' => []]);
});

it('keeps the lines of directives whose arguments it cannot read', function (): void {
    expect(bladeReferencesIn("@include('posts.card'\n@include('posts.footer' + )\n@include('posts.kept')"))->toBe([
        'views' => ['posts.kept:3'],
        'components' => [],
        'livewire' => [],
        'unread' => [1, 2],
    ]);
});

it('names a view file as Laravel renders it', function (string $path, ?string $expected): void {
    expect(new ViewNames()->ofPath($path))->toBe($expected);
})->with([
    'a Blade view' => ['resources/views/posts/index.blade.php', 'posts.index'],
    'a PHP view' => ['resources/views/legacy/page.php', 'legacy.page'],
    'a package view the project overrides' => ['resources/views/vendor/pagination/simple-tailwind.blade.php', 'pagination::simple-tailwind'],
    'an html mail component' => ['resources/views/vendor/mail/html/button.blade.php', 'mail::button'],
    'a text mail component' => ['resources/views/vendor/mail/text/themes/plain.blade.php', 'mail::themes.plain'],
    'a file beside the views' => ['resources/views/emails/logo.svg', null],
    'a file outside the views' => ['resources/js/app.blade.php', null],
]);

it('tells what the names of the views in a directory start with', function (string $directory, ?string $expected): void {
    expect(new ViewNames()->ofDirectory($directory))->toBe($expected);
})->with([
    'a directory of views' => ['resources/views/blade', 'blade.'],
    'one deeper, with a slash at its end' => ['resources/views/ui/forms/', 'ui.forms.'],
    'the views themselves' => ['resources/views', ''],
    'a directory outside the views' => ['packages/ui/views', null],
    'a directory whose name starts as the views do' => ['resources/views-old', null],
]);
