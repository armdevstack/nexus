<?php

declare(strict_types=1);

use Nexus\Laravel\ViewRender;
use Nexus\Php\PhpFileParser;

/**
 * @return list<string> each view the statements render, as "name:line", with "*" after a name
 *                      that is only the start of the name rendered and "?" after one of the
 *                      views the code chooses from
 */
function viewRendersIn(string $statements): array
{
    $code = "<?php\n\nnamespace App;\n\nuse Illuminate\\Mail\\Mailables\\Content;\nuse Illuminate\\Support\\Facades\\View;\n\n{$statements}\n";

    return array_map(
        static fn(ViewRender $render): string => $render->name . ($render->isPrefix ? '*' : '') . ($render->isOneOf ? '?' : '') . ":{$render->line}",
        services()->viewRenders()->in(new PhpFileParser()->parseCode($code)),
    );
}

it('finds the views code renders, in each way Laravel offers, and tells of each that it may render', function (string $statements, array $expected): void {
    expect(viewRendersIn($statements))->toBe($expected)
        ->and(services()->viewRenders()->mayRender($statements))->toBeTrue();
})->with([
    'the helper' => ["view('posts.index', ['posts' => \$posts]);\n\\view(view: 'posts/show');", ['posts.index:8', 'posts.show:9']],
    'the factory' => ["View::make('posts.index');\nview()->first(['posts.custom', 'posts.index']);\napp('view')->renderWhen(\$ok, 'posts.empty');", ['posts.index:8', 'posts.custom?:9', 'posts.index?:9', 'posts.empty:10']],
    'a response' => ["response()->view('errors.gone', [], 410);\n\\Response::view('errors.gone');", ['errors.gone:8', 'errors.gone:9']],
    'a mailable and a mail message' => ["\$this->markdown('emails.invoice');\n(new MailMessage())->view(['emails.html', 'emails.text']);\n\$this->text('emails.plain');", ['emails.invoice:8', 'emails.html:9', 'emails.text:9', 'emails.plain:10']],
    'a mail content' => ["new Content(markdown: 'emails.invoice');\nnew Content('emails.html', text: 'emails.text');", ['emails.invoice:8', 'emails.html:9', 'emails.text:9']],
    'a namespaced view' => ["view('mail::html/button');", ['mail::html.button:8']],
    'the layout of a view' => ["return view('livewire.posts')->layout('layouts.app');", ['layouts.app:8', 'livewire.posts:8']],
    'the layout of a view given a title first' => ["return view('livewire.posts')\n    ->title('Posts')\n    ->layout('layouts.app');", ['layouts.app:8', 'livewire.posts:8']],
    'a name built at runtime' => ["view(\"emails.{\$type}\");\nView::make('posts.' . \$page);\nview(\$view);", ['emails.*:8', 'posts.*:9', '*:10']],
    'a mail view built at runtime' => ['$this->markdown("emails.{$type}");', ['emails.*:8']],
    'a choice between views' => [
        "view(\$mcp ? 'mcp.authorize' : 'passport.authorize');\nview(\$custom ?: 'posts.index');\nview(\$view ?? 'posts.index');\nview(match (\$type) { 'a' => 'posts.a', default => 'posts.b' });",
        ['mcp.authorize?:8', 'passport.authorize?:8', '*?:9', 'posts.index?:9', '*?:10', 'posts.index?:10', 'posts.a?:11', 'posts.b?:11'],
    ],
]);

it('leaves out calls that render nothing, and calls on other objects whose name has no written start', function (): void {
    expect(viewRendersIn("view();\nview()->exists('posts.index');\n\$table->text(\$column);\n\$policy->view(\$user, \$post);\n\$this->text();\nresponse()->json([]);\n\$query->layout('grid');"))->toBe([]);
});

it('tells that code with none of the words a render needs renders nothing', function (): void {
    $code = "\$posts = Post::query()->latest()->get();\nreturn response()->json(\$posts);";

    expect(services()->viewRenders()->mayRender($code))->toBeFalse()
        ->and(viewRendersIn($code))->toBe([]);
});

it('tells whether a render can render a view, and whether it names it', function (string $name, bool $isPrefix, string $view, bool $renders, bool $names): void {
    $render = new ViewRender($name, $isPrefix, 1);

    expect([$render->renders($view), $render->names($view)])->toBe([$renders, $names]);
})->with([
    'the same view' => ['posts.index', false, 'posts.index', true, true],
    'another view' => ['posts.index', false, 'posts.indexes', false, false],
    'a view the runtime name can be' => ['emails.', true, 'emails.invoice', true, false],
    'a view the runtime name cannot be' => ['emails.', true, 'posts.index', false, false],
    'any view, for a name nothing is written of' => ['', true, 'posts.index', true, false],
]);

it('is not sure of a view the code chooses from others', function (): void {
    $render = new ViewRender('mcp.authorize', false, 1, true);

    expect([$render->renders('mcp.authorize'), $render->names('mcp.authorize')])->toBe([true, false]);
});
