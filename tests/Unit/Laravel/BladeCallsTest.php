<?php

declare(strict_types=1);

use Nexus\Laravel\BladeCall;

/**
 * @return list<string> the keys of the calls the view makes, in order
 */
function bladeCallsIn(string $view): array
{
    return array_map(static fn(BladeCall $call): string => $call->key(), services()->bladeCalls()->in($view));
}

it('reads the methods a view calls in its echoes, @php blocks, directives and bound attributes, each once', function (): void {
    $view = <<<'BLADE'
        <h1>{{ $post->title() }}</h1>
        {!! $post->renderedBody() !!}
        @if ($post->isPublished())
            <x-link :href="$post->url()" ::class="$literal->notCalled()">Read</x-link>
        @endif
        @foreach ($post->tags() as $tag)
            {{ $tag?->label() }} {{ $post->title() }}
        @endforeach
        @php
            $author = $post->author()->displayName();
        @endphp
        {{ \App\Support\Money::format($post->price) }} {{ App\Support\Money::round($post->price) }}
        BLADE;

    expect(bladeCallsIn($view))->toBe(['title', 'renderedbody', 'label', 'author', 'displayname', 'app\support\money::format', 'app\support\money::round', 'ispublished', 'tags', 'url']);
});

it('leaves out the calls Blade never runs: in comments, @verbatim blocks and markup', function (): void {
    $view = <<<'BLADE'
        {{-- {{ $post->hidden() }} --}}
        @verbatim
            {{ $post->verbatim() }}
        @endverbatim
        <p>Settings -> profile() and @@if($post->escaped())</p>
        {{ $post->shown() }}
        BLADE;

    expect(bladeCallsIn($view))->toBe(['shown']);
});

it('leaves out calls on what Laravel gives every view or on its own objects its helpers return, but not calls on what those return', function (): void {
    $view = <<<'BLADE'
        {{ $errors->first('title') }} {{ $loop->index }} {{ $attributes->merge(['class' => 'x']) }} {{ $this->total() }}
        {{ now()->format('Y') }} {{ \request()->input('q') }} {{ auth()->user()->isAdmin() }}
        {{ app()->getLocale() }} {{ session('cart')->total() }} {{ session()->get('cart') }}
        {{ Str::limit($post->body) }} {{ static::helper() }}
        {{ app(\App\Services\Stats::class)->totals() }} {{ $post->errors->count() }} {{ $post->now()->format('Y') }}
        BLADE;

    expect(bladeCallsIn($view))->toBe(['isadmin', 'total', 'totals', 'count', 'now', 'format']);
});
