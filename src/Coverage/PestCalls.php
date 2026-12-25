<?php

declare(strict_types=1);

namespace Nexus\Coverage;

use Override;
use PhpParser\Node;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeVisitorAbstract;

/**
 * Collects the descriptions of the tests a Pest file declares with `test()` and `it()`, inside
 * any `describe()` blocks, keyed by the method Pest declares for each.
 */
final class PestCalls extends NodeVisitorAbstract
{
    /**
     * @var list<string>
     */
    private array $describing = [];

    /**
     * @var array<string, string>
     */
    private array $descriptions = [];

    /**
     * @return array<string, string> method => description
     */
    public function descriptions(): array
    {
        return $this->descriptions;
    }

    /**
     * Enters a `describe()` block, or records a `test()` or an `it()` under the method Pest
     * declares for it, with the descriptions of the blocks around it. A call whose description
     * is neither a literal nor a class name is left out.
     */
    #[Override]
    public function enterNode(Node $node): null
    {
        $description = $this->description($node);

        if ($description === null) {
            return null;
        }

        $function = $this->function($node);

        if ($function === 'describe') {
            $this->describing[] = $description;
        } else {
            $described = Pest::describe($this->describing, $function === 'it' ? "it {$description}" : $description);
            $this->descriptions[Pest::methodName($described)] = $described;
        }

        return null;
    }

    /**
     * Leaves a `describe()` block, so the tests after it are no longer described by it.
     */
    #[Override]
    public function leaveNode(Node $node): null
    {
        if ($this->description($node) !== null && $this->function($node) === 'describe') {
            array_pop($this->describing);
        }

        return null;
    }

    /**
     * @return string|null the first argument of a call to `test()`, `it()` or `describe()`, when
     *                     it is a literal or a class name such as `PostController::class`
     */
    private function description(Node $node): ?string
    {
        if (! in_array($this->function($node), ['test', 'it', 'describe'], true) || ! $node instanceof FuncCall) {
            return null;
        }

        $value = ($node->getArgs()[0] ?? null)?->value;

        return match (true) {
            $value instanceof String_ => $value->value,
            $value instanceof ClassConstFetch && $value->class instanceof Name && $value->name instanceof Identifier && $value->name->toLowerString() === 'class' => $value->class->toString(),
            default => null,
        };
    }

    private function function(Node $node): ?string
    {
        return $node instanceof FuncCall && $node->name instanceof Name ? strtolower($node->name->getLast()) : null;
    }
}
