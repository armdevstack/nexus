<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\Ast;
use Nexus\Php\StringStart;
use PhpParser\Node;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeFinder;

/**
 * Finds the config keys code reads: through the `config()` helper, the `Config` facade, and
 * the repository `config()` or `app('config')` returns.
 */
final readonly class ConfigReads
{
    /**
     * The methods of the config repository that read a value, lowercase.
     */
    private const array READING = ['get', 'string', 'integer', 'float', 'boolean', 'array', 'collection', 'has', 'getmany', 'all'];

    /**
     * The names the `Config` facade is written by once resolved, lowercase.
     */
    private const array FACADES = ['illuminate\support\facades\config', 'config'];

    /**
     * @param StringStart $start reads the text a key built at runtime starts with
     */
    public function __construct(
        private StringStart $start,
    ) {}

    /**
     * @param Node|list<Node> $code such as a method, its names resolved
     *
     * @return list<ConfigRead> in source order
     */
    public function in(Node|array $code): array
    {
        $calls = new NodeFinder()->find($code, static fn(Node $node): bool => $node instanceof FuncCall || $node instanceof StaticCall || $node instanceof MethodCall);
        $reads = [];

        foreach ($calls as $call) {
            $argument = $this->readArgument($call);

            if ($argument !== false) {
                array_push($reads, ...$this->keys($argument, $call->getStartLine()));
            }
        }

        return $reads;
    }

    /**
     * @return Expr|null|false the key argument of a call that reads config, null for one that
     *                         reads all of it, such as `Config::all()`; false for any other call
     */
    private function readArgument(Node $call): Expr|false|null
    {
        return match (true) {
            $call instanceof FuncCall => $this->isFunction($call, 'config') ? $this->helperArgument($call) : false,
            $call instanceof StaticCall => $call->class instanceof Name && in_array($call->class->toLowerString(), self::FACADES, true) ? $this->repositoryArgument($call) : false,
            $call instanceof MethodCall => $this->isRepository($call->var) ? $this->repositoryArgument($call) : false,
            default => false,
        };
    }

    /**
     * @return Expr|false the key `config('app.name')` reads; false for `config()`, which
     *                    returns the repository, and for `config([...])`, which sets values
     */
    private function helperArgument(FuncCall $call): Expr|false
    {
        $key = $call->args === [] ? null : Ast::argument($call, 0, 'key');

        return $key === null || $key instanceof Array_ ? false : $key;
    }

    /**
     * @return Expr|null|false the key a repository method reads, null for `all()`; false for a
     *                         method that does not read
     */
    private function repositoryArgument(StaticCall|MethodCall $call): Expr|false|null
    {
        $method = strtolower(Ast::methodName($call) ?? '');

        if (! in_array($method, self::READING, true)) {
            return false;
        }

        return $method === 'all' ? null : Ast::argument($call, 0, $method === 'getmany' ? 'keys' : 'key') ?? false;
    }

    /**
     * Whether the expression is the config repository: `config()` with no key, or
     * `app('config')`.
     */
    private function isRepository(Expr $expression): bool
    {
        if (! $expression instanceof FuncCall) {
            return false;
        }

        return ($this->isFunction($expression, 'config') && $expression->args === [])
            || ($this->isFunction($expression, 'app') && Ast::string(Ast::argument($expression, 0, 'abstract')) === 'config');
    }

    private function isFunction(FuncCall $call, string $name): bool
    {
        return $call->name instanceof Name && $call->name->toLowerString() === $name;
    }

    /**
     * @param Expr|null $argument the key or keys read; null for all of the config
     *
     * @return list<ConfigRead>
     */
    private function keys(?Expr $argument, int $line): array
    {
        if ($argument instanceof Array_) {
            // getMany() and get() take a list of keys, or keys with their defaults.
            return array_values(array_map(fn(ArrayItem $item): ConfigRead => $this->key($item->key ?? $item->value, $line), $argument->items));
        }

        return [$argument === null ? new ConfigRead('', true, $line) : $this->key($argument, $line)];
    }

    private function key(Expr $key, int $line): ConfigRead
    {
        return new ConfigRead($this->start->of($key), ! $key instanceof String_, $line);
    }
}
