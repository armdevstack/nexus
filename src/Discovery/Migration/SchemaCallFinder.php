<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration;

use Nexus\Php\Ast;
use Nexus\Php\KnownValues;
use Nexus\Php\StatementBudget;
use Nexus\Php\UnrolledStatement;
use Nexus\Php\Unroller;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;

/**
 * Finds the Schema facade calls of a migration method in source order, following the helper
 * methods it calls on $this, and the raw SQL statements among them, which may change the
 * schema too.
 */
final readonly class SchemaCallFinder
{
    private const array SCHEMA_CLASSES = ['schema', 'illuminate\support\facades\schema'];

    /**
     * The methods of Laravel's Migration class, which change no table.
     */
    private const array MIGRATION_METHODS = ['getconnection', 'shouldrun'];

    /**
     * @param Unroller $unroller walks the statements of a method in the order they run, a loop
     *                           over a known array once per entry
     * @param RawSql $rawSql tells which calls run raw SQL
     */
    public function __construct(
        private Unroller $unroller,
        private RawSql $rawSql,
    ) {}

    /**
     * @return list<SchemaCall> in the order they run, with helper methods expanded in place
     */
    public function find(Class_ $migration, ClassMethod $method, StatementBudget $budget): array
    {
        return $this->expand($migration, $method, KnownValues::in($migration), [], $budget);
    }

    /**
     * @param list<string> $callPath lowercase names of the methods being expanded
     *
     * @return list<SchemaCall>
     */
    private function expand(Class_ $migration, ClassMethod $method, KnownValues $values, array $callPath, StatementBudget $budget): array
    {
        $callPath[] = $method->name->toLowerString();
        $calls = [];

        foreach ($this->unroller->unroll($method->stmts ?? [], $values, $budget) as $statement) {
            array_push($calls, ...$this->statementCalls($migration, $statement, $callPath, $budget));
        }

        return $calls;
    }

    /**
     * @param list<string> $callPath
     *
     * @return list<SchemaCall>
     */
    private function statementCalls(Class_ $migration, UnrolledStatement $statement, array $callPath, StatementBudget $budget): array
    {
        $calls = [];

        foreach ($this->schemaCallsAndHelpers($migration, $statement) as $call) {
            $helper = $call instanceof MethodCall ? $this->helperMethod($migration, $call) : null;

            if ($helper === null) {
                $calls[] = new SchemaCall($call, $statement->values);
            } elseif (! in_array($helper->name->toLowerString(), $callPath, true)) {
                array_push($calls, ...$this->expand($migration, $helper, $statement->values->calling($helper, $call), $callPath, $budget));
            }
        }

        return $calls;
    }

    /**
     * @return list<StaticCall|MethodCall>
     */
    private function schemaCallsAndHelpers(Class_ $migration, UnrolledStatement $statement): array
    {
        $calls = [];
        $finder = new NodeFinder();
        // A blueprint callback's own calls are the blueprint parser's to read.
        $inCallbacks = [];

        foreach ($finder->find([$statement->statement], static fn(Node $node): bool => $node instanceof Closure || $node instanceof ArrowFunction) as $callback) {
            foreach ($finder->find([$callback], static fn(Node $node): bool => true) as $inner) {
                $inCallbacks[spl_object_id($inner)] = true;
            }
        }

        $nodes = $finder->find(
            [$statement->statement],
            fn(Node $node): bool => $this->isSchemaCall($node, $statement->values)
                || $this->rawSql->isCall($node)
                || $this->helperMethod($migration, $node) !== null
                || (! isset($inCallbacks[spl_object_id($node)]) && $this->isInheritedHelper($migration, $node)),
        );

        foreach ($nodes as $node) {
            if ($node instanceof StaticCall || $node instanceof MethodCall) {
                $calls[] = $node;
            }
        }

        return $calls;
    }

    /**
     * Whether the node is a call to a method of the migration that its class does not declare,
     * such as `$this->addTimestamps('posts')` from a parent or a trait, or `parent::up()`:
     * code Nexus does not read, which may change any table. Laravel's own Migration methods
     * change none.
     */
    public function isInheritedHelper(Class_ $migration, Node $node): bool
    {
        $name = $node instanceof MethodCall || $node instanceof StaticCall ? Ast::methodName($node) : null;
        $onMigration = ($node instanceof MethodCall && $node->var instanceof Variable && $node->var->name === 'this')
            || ($node instanceof StaticCall && $node->class instanceof Name && in_array($node->class->toLowerString(), ['parent', 'self', 'static'], true));

        if (! $onMigration || $name === null || in_array(strtolower($name), self::MIGRATION_METHODS, true)) {
            return false;
        }

        return ($node instanceof StaticCall && $node->class instanceof Name && $node->class->toLowerString() === 'parent') || $migration->getMethod($name) === null;
    }

    private function helperMethod(Class_ $migration, Node $node): ?ClassMethod
    {
        if (! $node instanceof MethodCall || ! $node->var instanceof Variable || $node->var->name !== 'this') {
            return null;
        }

        $name = Ast::methodName($node);

        return $name === null ? null : $migration->getMethod($name);
    }

    /**
     * A call to the Schema facade, or to the builder of a connection, made at once
     * (`Schema::connection('logs')->create(...)`) or kept in a variable first.
     */
    private function isSchemaCall(Node $node, KnownValues $values): bool
    {
        if ($node instanceof StaticCall) {
            return $this->isSchemaFacade($node->class);
        }

        $builder = $node instanceof MethodCall ? $values->resolve($node->var) : null;

        return $builder instanceof StaticCall
            && $this->isSchemaFacade($builder->class)
            && strcasecmp(Ast::methodName($builder) ?? '', 'connection') === 0;
    }

    private function isSchemaFacade(Name|Expr $class): bool
    {
        return $class instanceof Name && in_array($class->toLowerString(), self::SCHEMA_CLASSES, true);
    }
}
