<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration\Blueprint;

use Nexus\Discovery\Migration\Schema\ForeignKey;
use Nexus\Graph\Confidence;
use Nexus\Laravel\Naming;
use Nexus\Php\Ast;
use PhpParser\Node\Expr\MethodCall;

/**
 * Reads the foreign key a definition declares: `->constrained()` or `->references()->on()`.
 */
final readonly class ForeignKeyDefinition
{
    /**
     * @param Naming $naming Laravel's naming rules, which give the referenced table and the
     *                       constraint name a definition leaves out
     */
    public function __construct(
        private Naming $naming,
    ) {}

    /**
     * The key a foreign id column declares with constrained(), or with references() and on().
     *
     * @param ReferencedKey|null $model the key a foreignIdFor() model points at
     */
    public function ofColumn(BlueprintCall $call, string $column, ?ReferencedKey $model = null): ?ForeignKey
    {
        $definition = $call->foreignKeyCall();

        if ($definition === null) {
            return null;
        }

        if (strcasecmp(Ast::methodName($definition) ?? '', 'constrained') === 0) {
            return $this->constrained($call, $definition, $column, $model);
        }

        // ForeignIdColumnDefinition::references() is a method, found in any case, and its
        // second argument names the constraint.
        return $this->references($call, $definition, $column, $call->stringOf(Ast::argument($definition, 1, 'indexName')));
    }

    /**
     * The key `$table->foreign('column')` declares with references() and on().
     *
     * @param string|null $name the constraint name given to foreign()
     */
    public function ofForeign(BlueprintCall $call, string $column, ?string $name): ?ForeignKey
    {
        // After foreign(), references() is a Fluent attribute: Laravel matches it by its exact
        // name and keeps only its first argument.
        $references = $call->modifier('references');

        return $references === null ? null : $this->references($call, $references, $column, $name);
    }

    /**
     * ForeignIdColumnDefinition::constrained(): the table and column passed, else the model's,
     * else Laravel's convention. A value the source passes but Nexus cannot read is reported,
     * and the convention stands in for it.
     */
    private function constrained(BlueprintCall $call, MethodCall $constrained, string $column, ?ReferencedKey $model): ForeignKey
    {
        $referencedColumn = $this->passed($call, $constrained, 1, 'column') ?? $model->column ?? 'id';
        $explicitTable = $this->passed($call, $constrained, 0, 'table');
        $table = $explicitTable
            ?? $model->table
            ?? $this->naming->tableForForeignKey($column, $referencedColumn);

        return new ForeignKey(
            $this->passed($call, $constrained, 2, 'indexName') ?? $this->naming->foreignKeyName($call->table, [$column]),
            $column,
            $table,
            $referencedColumn,
            $explicitTable === null ? Confidence::Inferred : Confidence::Certain,
            $call->location,
        );
    }

    /**
     * @return string|null the string passed to constrained(), or null when none is passed or,
     *                     after a notice, when it cannot be read
     */
    private function passed(BlueprintCall $call, MethodCall $constrained, int $position, string $parameter): ?string
    {
        $argument = Ast::argument($constrained, $position, $parameter);

        if ($argument === null || Ast::isNull($argument)) {
            return null;
        }

        $value = $call->stringOf($argument);

        if ($value === null) {
            $call->keyNotice("The {$parameter} passed to constrained() cannot be read from the source; Nexus uses Laravel's default instead.");
        }

        return $value;
    }

    /**
     * @param MethodCall $references the references() call that names the referenced column
     * @param string|null $name the constraint name the source gives, if any
     */
    private function references(BlueprintCall $call, MethodCall $references, string $column, ?string $name): ?ForeignKey
    {
        $on = $call->modifier('on');

        if ($on === null) {
            return null;
        }

        $table = $call->stringOf(Ast::argument($on, 0, 'table'));
        $referencedColumns = $call->stringsOf(Ast::argument($references, 0, 'columns') ?? Ast::argument($references, 0, 'column'));

        if ($table === null || $referencedColumns === null) {
            $call->keyNotice("The table or column the foreign key on {$column} references cannot be read from the source; the key is not recorded.");

            return null;
        }

        if (count($referencedColumns) !== 1) {
            $call->keyNotice("The foreign key on {$column} references several columns; Nexus records keys of one column, so it is not recorded.");

            return null;
        }

        return new ForeignKey(
            $name ?? $this->naming->foreignKeyName($call->table, [$column]),
            $column,
            $table,
            $referencedColumns[0],
            Confidence::Certain,
            $call->location,
        );
    }
}
