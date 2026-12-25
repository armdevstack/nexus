<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration\Blueprint;

use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Discovery\Migration\UnreadLog;
use Nexus\Graph\SourceLocation;
use Nexus\Php\Ast;
use Nexus\Php\ClassIndex;
use Nexus\Php\KnownValues;
use Nexus\Php\MethodChain;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;

/**
 * One statement on the blueprint, such as `$table->string('title')->nullable()`.
 */
final readonly class BlueprintCall
{
    /**
     * The methods that return a ForeignIdColumnDefinition, whose constrained() and references()
     * turn the rest of the chain into the definition of a foreign key.
     */
    private const array FOREIGN_ID_METHODS = ['foreignId', 'foreignUuid', 'foreignUlid', 'foreignIdFor', 'foreignUuidFor', 'foreignUlidFor'];

    private const array FOREIGN_KEY_METHODS = ['constrained', 'references'];

    /**
     * @param string $method the Blueprint method as Nexus knows it, whatever case the migration
     *                       writes it in
     * @param MethodChain $chain the call of the Blueprint method first, then its modifiers
     * @param string $table the table the blueprint changes
     * @param SourceLocation $location the line of the statement
     * @param ClassIndex $classes the project classes, where a model the call names is read
     * @param KnownValues $values what the source says about variables at the statement
     * @param UnreadLog $unread where a notice of the statement is kept, for the parser to mark
     *                          the table as not fully read
     */
    public function __construct(
        public string $method,
        public MethodChain $chain,
        public string $table,
        public SourceLocation $location,
        public ClassIndex $classes,
        private DiagnosticScope $diagnostics,
        private KnownValues $values,
        private UnreadLog $unread,
    ) {}

    /**
     * The argument of the Blueprint method passed at the position or under the parameter name,
     * as written; null when the call does not pass it or unpacks its arguments (`...$columns`).
     */
    public function argument(int $position, string $name): ?Expr
    {
        return Ast::argument($this->chain->first(), $position, $name);
    }

    /**
     * @return list<Expr> every argument of the Blueprint method as written, in source order
     */
    public function arguments(): array
    {
        return Ast::arguments($this->chain->first());
    }

    /**
     * The string the argument at the position or under the parameter name holds, read through
     * what the source says about variables and constants; null when there is none or the
     * source does not say.
     */
    public function string(int $position, string $name): ?string
    {
        return $this->stringOf($this->argument($position, $name));
    }

    /**
     * The strings the argument at the position or under the parameter name holds: the string
     * itself, or each entry of an array of strings; null when the source does not say.
     *
     * @return list<string>|null
     */
    public function strings(int $position, string $name): ?array
    {
        return $this->stringsOf($this->argument($position, $name));
    }

    /**
     * The string an expression of this call holds, such as an argument of `constrained()`.
     */
    public function stringOf(?Expr $expression): ?string
    {
        return $this->values->string($expression);
    }

    /**
     * @return list<string>|null the strings of a string or of an array of strings
     */
    public function stringsOf(?Expr $expression): ?array
    {
        return $this->values->strings($expression);
    }

    /**
     * The name passed at the position, or Laravel's default when the call passes none or
     * null; null, after a notice, when the source passes one that cannot be read, or none
     * where Laravel needs one.
     *
     * @param string $what what the name names, for the notice
     */
    public function name(int $position, string $parameter, ?string $default = null, string $what = 'column name'): ?string
    {
        $passed = $this->passed($position, $parameter);
        $name = $passed === null ? $default : $this->stringOf($passed);

        if ($name === null) {
            $this->notice("The {$what} passed to {$this->method}() cannot be read from the source.");
        }

        return $name;
    }

    /**
     * The name passed at the position, where the call may pass none; null when it passes none,
     * and, after a notice, when the source passes one that cannot be read.
     */
    public function optionalName(int $position, string $parameter, string $what): ?string
    {
        return $this->passed($position, $parameter) === null ? null : $this->name($position, $parameter, what: $what);
    }

    /**
     * @return Expr|null the argument at the position, unless it is missing or null
     */
    private function passed(int $position, string $parameter): ?Expr
    {
        $argument = $this->argument($position, $parameter);

        return $argument === null || Ast::isNull($this->values->resolve($argument)) ? null : $argument;
    }

    /**
     * The fully qualified class an argument such as `User::class` names; null for any other
     * argument.
     */
    public function className(int $position, string $name): ?string
    {
        return $this->values->className($this->argument($position, $name));
    }

    /**
     * The first call of the method after the Blueprint method, such as `nullable()` or `on()`,
     * matched by its exact name as Laravel reads modifiers; null when the chain has none.
     */
    public function modifier(string $method): ?MethodCall
    {
        return $this->chain->find($method);
    }

    /**
     * The constrained() or references() of a foreign id column, after which the chain defines
     * the foreign key. Any other column keeps those calls as attributes, and has none.
     */
    public function foreignKeyCall(): ?MethodCall
    {
        if (! in_array($this->method, self::FOREIGN_ID_METHODS, true)) {
            return null;
        }

        return array_find(
            array_slice($this->chain->calls, 1),
            static fn(MethodCall $call): bool => in_array(strtolower(Ast::methodName($call) ?? ''), self::FOREIGN_KEY_METHODS, true),
        );
    }

    /**
     * Whether the column allows null: a nullable() of the column itself, so not one that comes
     * after constrained() and sets the foreign key.
     */
    public function isNullable(): bool
    {
        $nullable = array_find($this->columnCalls(), static fn(MethodCall $call): bool => Ast::methodName($call) === 'nullable');

        return $nullable !== null && ($this->values->bool(Ast::argument($nullable, 0, 'value')) ?? true);
    }

    /**
     * @return list<MethodCall> the calls after the first that set the column
     */
    private function columnCalls(): array
    {
        $calls = array_slice($this->chain->calls, 1);
        $foreignKey = $this->foreignKeyCall();

        return $foreignKey === null ? $calls : array_slice($calls, 0, (int) array_search($foreignKey, $calls, true));
    }

    /**
     * Reports a notice at the line of the statement, such as a name the source does not spell
     * out, and keeps the line as one left unread: the columns of the table may differ.
     */
    public function notice(string $message): void
    {
        $this->diagnostics->notice($message, $this->location);
        $this->unread->note($this->location);
    }

    /**
     * Reports a notice about a foreign key alone, such as one that spans several columns: the
     * columns of the table are read all the same, so the table is not left unread.
     */
    public function keyNotice(string $message): void
    {
        $this->diagnostics->notice($message, $this->location);
    }
}
