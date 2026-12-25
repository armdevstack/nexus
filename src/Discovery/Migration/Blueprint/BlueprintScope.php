<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration\Blueprint;

use Nexus\Discovery\Migration\MigrationContext;
use Nexus\Php\KnownValues;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Stmt\ClassMethod;

/**
 * The table a blueprint callback changes and the variable that holds the blueprint in it.
 */
final readonly class BlueprintScope
{
    /**
     * @param list<string> $helpers lowercase names of the helper methods being expanded
     */
    public function __construct(
        public string $table,
        public string $variable,
        public MigrationContext $migration,
        public KnownValues $values,
        public array $helpers = [],
    ) {}

    /**
     * The same scope at another statement of the callback, with what the source says about
     * variables there, such as the variable of the loop the statement runs in.
     */
    public function with(KnownValues $values): self
    {
        return new self($this->table, $this->variable, $this->migration, $values, $this->helpers);
    }

    /**
     * The scope inside a callback the blueprint runs, such as the one of `$table->after()`.
     */
    public function inside(Closure|ArrowFunction $callback, string $variable): self
    {
        return new self($this->table, $variable, $this->migration, $this->values->inside($callback), $this->helpers);
    }

    /**
     * @return self|null the scope inside a helper method, or null when the helper is already being expanded
     */
    public function enter(ClassMethod $helper, MethodCall $call, string $variable): ?self
    {
        $name = $helper->name->toLowerString();

        if (in_array($name, $this->helpers, true)) {
            return null;
        }

        return new self($this->table, $variable, $this->migration, $this->values->calling($helper, $call), [...$this->helpers, $name]);
    }
}
