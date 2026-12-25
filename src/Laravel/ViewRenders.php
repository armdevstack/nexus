<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\Ast;
use Nexus\Php\StringStart;
use PhpParser\Node;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Match_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\MatchArm;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeFinder;

/**
 * Finds the views code renders: through the `view()` helper and the view factory, a response,
 * a mail `Content`, the `view()`, `markdown()` and `text()` of a mailable or a mail message,
 * and the layout a view is given with `layout()` or `extends()`, as Livewire does.
 */
final readonly class ViewRenders
{
    /**
     * The methods of the view factory that render a view, lowercase => the position and the
     * name of the parameter that names it.
     */
    private const array FACTORY_METHODS = ['make' => [0, 'view'], 'first' => [0, 'views'], 'renderwhen' => [1, 'view'], 'renderunless' => [1, 'view']];

    /**
     * The names the `View` facade is written by once resolved, lowercase.
     */
    private const array VIEW_FACADES = ['illuminate\support\facades\view', 'view'];

    /**
     * The names the `Response` facade is written by once resolved, lowercase.
     */
    private const array RESPONSE_FACADES = ['illuminate\support\facades\response', 'response'];

    /**
     * The methods a mailable, a mail message and a notification's mail message name a view by,
     * lowercase.
     */
    private const array MAIL_METHODS = ['view', 'markdown', 'text'];

    /**
     * The methods that give a rendered view its layout, as a Livewire view does, lowercase.
     */
    private const array LAYOUT_METHODS = ['layout', 'extends'];

    /**
     * The parameters of a mail `Content` that name a view, by position.
     */
    private const array CONTENT_VIEWS = ['view', 'html', 'text', 'markdown'];

    private const string CONTENT = 'illuminate\mail\mailables\content';

    /**
     * The words code that renders a view holds: the helper, the facade or the factory's name,
     * a mail method, or a mail `Content`.
     */
    private const string MENTIONS = '/view|markdown|text|content/i';

    /**
     * @param StringStart $start reads the text a name built at runtime starts with
     * @param ViewNames $names turns a name as written into the one Laravel looks up
     */
    public function __construct(
        private StringStart $start,
        private ViewNames $names,
    ) {}

    /**
     * A call on an object Nexus cannot tell, such as `$this->text()`, counts only with a name
     * that starts with written text: `text()` and `view()` mean other things on many objects,
     * such as a schema blueprint or a policy.
     *
     * @param Node|list<Node> $code such as a method, its names resolved
     *
     * @return list<ViewRender> line by line, a call before the call it is made on, as with
     *                          `view('posts')->layout('app')`
     */
    public function in(Node|array $code): array
    {
        $calls = new NodeFinder()->find($code, static fn(Node $node): bool => $node instanceof FuncCall || $node instanceof StaticCall || $node instanceof MethodCall || $node instanceof New_);
        $renders = [];

        foreach ($calls as $call) {
            array_push($renders, ...$this->rendered($call));
        }

        return $renders;
    }

    /**
     * Whether code may render a view, which code that holds none of the words a render needs
     * does not, so it need not be read.
     *
     * @param string $code PHP source
     */
    public function mayRender(string $code): bool
    {
        return preg_match(self::MENTIONS, $code) === 1;
    }

    /**
     * The views an argument names, as a Blade directive takes them: a name, a name built at
     * runtime, a list such as `@includeFirst` takes, or a choice between names.
     *
     * @param bool $oneOf whether only one of the views is rendered, as with `@includeFirst`
     *
     * @return list<ViewRender>
     */
    public function named(Expr $argument, int $line, bool $oneOf = false): array
    {
        return $this->views($argument, $line, true, $oneOf);
    }

    /**
     * @return list<ViewRender> the views the call renders, none for a call that renders none
     */
    private function rendered(Node $call): array
    {
        return match (true) {
            $call instanceof FuncCall => $this->isFunction($call, 'view') && $call->args !== [] ? $this->views(Ast::argument($call, 0, 'view'), $call->getStartLine(), true) : [],
            $call instanceof StaticCall => $this->staticCall($call),
            $call instanceof MethodCall => $this->methodCall($call),
            $call instanceof New_ => $this->content($call),
            default => [],
        };
    }

    /**
     * @return list<ViewRender>
     */
    private function staticCall(StaticCall $call): array
    {
        $class = $call->class instanceof Name ? $call->class->toLowerString() : null;
        $method = strtolower(Ast::methodName($call) ?? '');

        return match (true) {
            in_array($class, self::VIEW_FACADES, true) => $this->factoryCall($call, $method),
            in_array($class, self::RESPONSE_FACADES, true) && $method === 'view' => $this->views(Ast::argument($call, 0, 'view'), $call->getStartLine(), true),
            default => [],
        };
    }

    /**
     * @return list<ViewRender>
     */
    private function methodCall(MethodCall $call): array
    {
        $method = strtolower(Ast::methodName($call) ?? '');

        return match (true) {
            $this->isFactory($call->var) => $this->factoryCall($call, $method),
            $this->isFunction($call->var, 'response') && $method === 'view' => $this->views(Ast::argument($call, 0, 'view'), $call->getStartLine(), true),
            in_array($method, self::LAYOUT_METHODS, true) && $this->rendersAlong($call->var) => $this->views(Ast::argument($call, 0, 'view'), $call->getStartLine(), true),
            in_array($method, self::MAIL_METHODS, true) => $this->views(Ast::argument($call, 0, $method === 'text' ? 'textView' : 'view'), $call->getStartLine(), false),
            default => [],
        };
    }

    /**
     * @return list<ViewRender>
     */
    private function factoryCall(StaticCall|MethodCall $call, string $method): array
    {
        $parameter = self::FACTORY_METHODS[$method] ?? null;

        // first() renders the first of its views that exists.
        return $parameter === null ? [] : $this->views(Ast::argument($call, ...$parameter), $call->getStartLine(), true, $method === 'first');
    }

    /**
     * @return list<ViewRender> the views a mail `Content` names
     */
    private function content(New_ $new): array
    {
        if (! $new->class instanceof Name || $new->class->toLowerString() !== self::CONTENT) {
            return [];
        }

        $renders = [];

        foreach (self::CONTENT_VIEWS as $position => $name) {
            $view = Ast::argument($new, $position, $name);

            if ($view !== null && ! Ast::isNull($view)) {
                array_push($renders, ...$this->views($view, $new->getStartLine(), true));
            }
        }

        return $renders;
    }

    /**
     * Whether the expression renders a view, itself or through a call it is made on in turn,
     * as `view('posts')->title('Posts')` does.
     */
    private function rendersAlong(Expr $expression): bool
    {
        while ($expression instanceof MethodCall && $this->rendered($expression) === []) {
            $expression = $expression->var;
        }

        return $this->rendered($expression) !== [];
    }

    /**
     * Whether the expression is the view factory: `view()` with no view, or `app('view')`.
     */
    private function isFactory(Expr $expression): bool
    {
        if (! $expression instanceof FuncCall) {
            return false;
        }

        return ($this->isFunction($expression, 'view') && $expression->args === [])
            || ($this->isFunction($expression, 'app') && Ast::string(Ast::argument($expression, 0, 'abstract')) === 'view');
    }

    private function isFunction(Expr $expression, string $name): bool
    {
        return $expression instanceof FuncCall && $expression->name instanceof Name && $expression->name->toLowerString() === $name;
    }

    /**
     * @param Expr|null $argument the view, the views such as `first()` takes, or a choice
     *                            between views, such as a condition makes
     * @param bool $known whether the call surely renders a view, so a name built with no
     *                    written text counts too
     * @param bool $oneOf whether the call renders one of the views, not each of them
     *
     * @return list<ViewRender>
     */
    private function views(?Expr $argument, int $line, bool $known, bool $oneOf = false): array
    {
        return match (true) {
            $argument === null => [],
            // A mail message's view() takes the html and the text view, and renders both.
            $argument instanceof Array_ => $this->each(array_map(static fn(ArrayItem $item): Expr => $item->value, $argument->items), $line, $known, $oneOf),
            $argument instanceof Ternary => $this->each([$argument->if ?? $argument->cond, $argument->else], $line, $known, true),
            $argument instanceof Coalesce => $this->each([$argument->left, $argument->right], $line, $known, true),
            $argument instanceof Match_ => $this->each(array_map(static fn(MatchArm $arm): Expr => $arm->body, $argument->arms), $line, $known, true),
            default => $this->view($argument, $line, $known, $oneOf),
        };
    }

    /**
     * @param array<Expr> $arguments
     *
     * @return list<ViewRender>
     */
    private function each(array $arguments, int $line, bool $known, bool $oneOf): array
    {
        return array_merge(...array_map(fn(Expr $argument): array => $this->views($argument, $line, $known, $oneOf), array_values($arguments)));
    }

    /**
     * @return list<ViewRender> the view the name renders, none for a name with no written start
     *                          on a call that may render no view
     */
    private function view(Expr $argument, int $line, bool $known, bool $oneOf): array
    {
        $name = $this->names->normalize($this->start->of($argument));

        return $name === '' && ! $known ? [] : [new ViewRender($name, ! $argument instanceof String_, $line, $oneOf)];
    }
}
