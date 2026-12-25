<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\Ast;
use Nexus\Php\PhpFileParser;
use Nexus\Php\UnparsableFile;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Expression;

/**
 * Reads what a Blade view refers to, as the Blade compiler finds it: the views its directives
 * render, such as `@extends`, `@include` and `@component`, the components of its `<x-...>`
 * tags, the Livewire components it embeds, and the views the PHP of its `@php` blocks and
 * echoes renders. Comments, `@verbatim` blocks and `@php` blocks hold no directives or tags,
 * as Blade compiles none in them.
 */
final readonly class BladeReferences
{
    /**
     * The directives that render a view, lowercase => the position and the name of each
     * parameter that names one.
     */
    private const array DIRECTIVES = [
        'extends' => [[0, 'view']],
        'extendsfirst' => [[0, 'views']],
        'include' => [[0, 'view']],
        'includeif' => [[0, 'view']],
        'includewhen' => [[1, 'view']],
        'includeunless' => [[1, 'view']],
        'includefirst' => [[0, 'views']],
        'includeisolated' => [[0, 'view']],
        'each' => [[0, 'view'], [3, 'empty']],
        'component' => [[0, 'view']],
        'componentfirst' => [[0, 'names']],
    ];

    /**
     * The directive that names a component class instead of a view when what it is given
     * holds `::class` or a backslash, as `CompilesComponents::compileComponent()` tells them.
     */
    private const string COMPONENT_DIRECTIVE = 'component';

    private const string LIVEWIRE_DIRECTIVE = 'livewire';

    /**
     * The directive that runs the PHP expression it is given, `@php($total = 0)`.
     */
    private const string PHP_DIRECTIVE = 'php';

    /**
     * A component tag, `<x-alert>` or `<x:alert>`, as `ComponentTagCompiler` finds it.
     */
    private const string COMPONENT_TAG = '/<\s*x[-:]([\w\-:.]+)/';

    /**
     * A Livewire tag, `<livewire:counter />`.
     */
    private const string LIVEWIRE_TAG = '/<livewire:([\w\-:.]+)/';

    /**
     * The tag that renders the component its `component` attribute names at runtime.
     */
    private const string DYNAMIC_COMPONENT = 'dynamic-component';

    /**
     * The Livewire tags that embed the component an attribute names at runtime:
     * `<livewire:dynamic-component :is="...">` and `<livewire:is :component="...">`.
     */
    private const array DYNAMIC_LIVEWIRE = ['dynamic-component', 'is'];

    /**
     * The Livewire tags of its scripts and styles, which embed no component.
     */
    private const array LIVEWIRE_ASSETS = ['styles', 'scripts'];

    /**
     * What `@each` renders for no items when that is raw text rather than a view.
     */
    private const string RAW_TEXT = 'raw|';

    /**
     * @param BladeDirectives $directives finds the directives of the view
     * @param PhpFileParser $parser reads the arguments of a directive, and the PHP of the
     *                             view, which are PHP
     * @param ViewRenders $renders reads the views an argument or a piece of PHP names
     * @param BladeSource $source tells the parts of the view Blade compiles from those it keeps
     *                            as they are
     */
    public function __construct(
        private BladeDirectives $directives,
        private PhpFileParser $parser,
        private ViewRenders $renders,
        private BladeSource $source,
    ) {}

    /**
     * @param string $code the Blade source of a view
     */
    public function in(string $code): BladeView
    {
        $blade = $this->source->markup($code);
        [$references, $unread] = $this->php($code);

        $names = [...array_keys(self::DIRECTIVES), self::LIVEWIRE_DIRECTIVE, self::PHP_DIRECTIVE];

        foreach ($this->directives->in($blade, $names) as $directive) {
            $found = $this->directive($directive);

            if ($found === null) {
                $unread[] = $directive->line;
            } else {
                array_push($references, ...$found);
            }
        }

        sort($unread);

        $tags = $this->tags($blade, self::COMPONENT_TAG);
        $components = array_filter($tags, static fn(array $tag): bool => ! in_array($tag[0], ['slot', self::DYNAMIC_COMPONENT], true) && ! str_starts_with($tag[0], 'slot:'));
        $livewireTags = array_filter($this->tags($blade, self::LIVEWIRE_TAG), static fn(array $tag): bool => ! in_array($tag[0], self::LIVEWIRE_ASSETS, true));
        $livewire = array_filter($livewireTags, static fn(array $tag): bool => ! in_array($tag[0], self::DYNAMIC_LIVEWIRE, true));
        $dynamic = [
            ...array_filter($tags, static fn(array $tag): bool => $tag[0] === self::DYNAMIC_COMPONENT),
            ...array_filter($livewireTags, static fn(array $tag): bool => in_array($tag[0], self::DYNAMIC_LIVEWIRE, true)),
        ];

        return new BladeView(
            $this->sorted([
                ...array_filter($references, static fn(object $reference): bool => $reference instanceof ViewRender),
                ...array_map(static fn(array $tag): ViewRender => new ViewRender('', true, $tag[1], true), $dynamic),
            ]),
            $this->sorted([
                ...array_filter($references, static fn(object $reference): bool => $reference instanceof BladeComponent),
                ...array_map(static fn(array $tag): BladeComponent => new BladeComponent(...$tag), $components),
            ]),
            $this->sorted([
                ...array_filter($references, static fn(object $reference): bool => $reference instanceof LivewireComponent),
                ...array_map(static fn(array $tag): LivewireComponent => new LivewireComponent(...$tag), $livewire),
            ]),
            $unread,
        );
    }

    /**
     * @return array{list<ViewRender>, list<int>} the views the PHP of the `@php` blocks and
     *                                            echoes renders, and the lines of the PHP
     *                                            that may render one and Nexus cannot read
     */
    private function php(string $code): array
    {
        $views = [];
        $unread = [];

        foreach (array_filter($this->source->php($code), fn(BladeCode $php): bool => $this->renders->mayRender($php->code)) as $php) {
            $statements = $this->parsed("{$php->code}\n?>", $php->line);

            if ($statements === null) {
                $unread[] = $php->line;
            } else {
                array_push($views, ...$this->renders->in($statements));
            }
        }

        return [$views, $unread];
    }

    /**
     * @return list<ViewRender|BladeComponent|LivewireComponent>|null what the directive refers
     *                                                                to; null for arguments
     *                                                                Nexus cannot read
     */
    private function directive(BladeDirective $found): ?array
    {
        [$directive, $arguments, $line] = [$found->name, $found->arguments, $found->line];

        if ($directive === self::PHP_DIRECTIVE) {
            return $arguments === null || ! $this->renders->mayRender($arguments) ? [] : $this->expression($arguments, $line);
        }

        $call = $arguments === null ? null : $this->call($arguments, $line);

        if ($call === null) {
            return null;
        }

        if ($directive === self::LIVEWIRE_DIRECTIVE) {
            return $this->livewire(Ast::argument($call, 0, 'name'), $line);
        }

        $class = $directive === self::COMPONENT_DIRECTIVE ? $this->componentClass(Ast::argument($call, 0, 'view')) : null;

        if ($class !== null) {
            return [new BladeComponent($class, $line, isClass: true)];
        }

        $views = [];

        foreach (self::DIRECTIVES[$directive] as [$position, $name]) {
            $argument = Ast::argument($call, $position, $name);
            array_push($views, ...($argument === null ? [] : $this->renders->named($argument, $line, str_ends_with($directive, 'first'))));
        }

        return array_values(array_filter($views, static fn(ViewRender $view): bool => ! str_starts_with($view->name, self::RAW_TEXT)));
    }

    /**
     * @return string|null the class `@component` is given, written as `Alert::class` or as a
     *                     string with a backslash; null for a view
     */
    private function componentClass(?Expr $component): ?string
    {
        $string = Ast::string($component);

        return Ast::className($component) ?? ($string !== null && str_contains($string, '\\') ? $string : null);
    }

    /**
     * @param string $expression with its parentheses
     *
     * @return list<ViewRender>|null the views the expression of `@php(...)` renders; null for
     *                               one Nexus cannot read
     */
    private function expression(string $expression, int $line): ?array
    {
        $statements = $this->parsed("{$expression};", $line);

        return $statements === null ? null : $this->renders->in($statements);
    }

    /**
     * @param string $arguments with their parentheses
     */
    private function call(string $arguments, int $line): ?FuncCall
    {
        $statement = $this->parsed("directive{$arguments};", $line)[0] ?? null;

        return $statement instanceof Expression && $statement->expr instanceof FuncCall ? $statement->expr : null;
    }

    /**
     * @param string $code PHP statements, without the opening tag
     * @param int $line the line of the view the code starts on, which its nodes keep
     *
     * @return list<Stmt>|null null for code Nexus cannot read
     */
    private function parsed(string $code, int $line): ?array
    {
        try {
            return $this->parser->parseCode('<?php' . str_repeat("\n", $line - 1) . " {$code}");
        } catch (UnparsableFile) {
            return null;
        }
    }

    /**
     * @return list<ViewRender|LivewireComponent> the component a name embeds; any view for a
     *                                            name built at runtime
     */
    private function livewire(?Expr $name, int $line): array
    {
        return match (true) {
            $name === null => [],
            $name instanceof String_ => [new LivewireComponent($name->value, $line)],
            default => [new ViewRender('', true, $line, true)],
        };
    }

    /**
     * @return list<array{string, int}> the name in each tag, with its line
     */
    private function tags(string $blade, string $pattern): array
    {
        preg_match_all($pattern, $blade, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

        return array_map(fn(array $match): array => [$match[1][0], $this->line($blade, $match[0][1])], $matches);
    }

    private function line(string $blade, int $offset): int
    {
        return substr_count($blade, "\n", 0, $offset) + 1;
    }

    /**
     * @template T of ViewRender|BladeComponent|LivewireComponent
     *
     * @param array<T> $references
     *
     * @return list<T> by line, in the order found within a line
     */
    private function sorted(array $references): array
    {
        $references = array_values($references);
        usort($references, static fn(ViewRender|BladeComponent|LivewireComponent $a, ViewRender|BladeComponent|LivewireComponent $b): int => $a->line <=> $b->line);

        return $references;
    }
}
