<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration;

use Nexus\Discovery\Migration\Change\RunStatement;
use Nexus\Graph\SourceLocation;
use Nexus\Php\Ast;
use Nexus\Php\KnownValues;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\InterpolatedStringPart;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\InterpolatedString;

/**
 * Knows the calls of a migration that run raw SQL, which Nexus does not replay, and tells
 * whether the SQL may change the columns of a table.
 */
final readonly class RawSql
{
    /**
     * The methods that take nothing but SQL, such as `statement()` on the DB facade, a
     * connection or PDO. A call of one counts on any object, since a migration rarely calls a
     * method of these names for anything else, so that an argument Nexus cannot read is SQL it
     * cannot read.
     */
    private const array SQL_ONLY = ['statement', 'unprepared', 'affectingstatement', 'exec'];

    /**
     * The methods of a connection that also run SQL given as a string, and whose names the
     * query builder shares; they count only on the DB facade, a connection or PDO.
     */
    private const array SQL_TOO = ['select', 'selectone', 'selectresultsets', 'scalar', 'cursor', 'insert', 'update', 'delete', 'query'];

    /**
     * The calls that give a connection or PDO, on which a method runs SQL.
     */
    private const array CONNECTIONS = ['connection', 'getconnection', 'getpdo'];

    private const array DB_FACADE = ['db', 'illuminate\support\facades\db'];

    /**
     * What stands for a part of the SQL the source does not spell out, such as the table
     * prefix in `'UPDATE ' . DB::getTablePrefix() . 'assets ...'`: no word can hold it.
     */
    private const string UNKNOWN = "\u{1}";

    /**
     * How a statement that makes, drops or renames a table opens. Indexes, views and rows do
     * not change columns.
     */
    private const string CHANGES_TABLE = '/^\s*(?:create\s+(?:temporary\s+)?table|drop\s+table|rename\s+table)\b/i';

    /**
     * How an ALTER TABLE statement opens, up to the name of the table.
     */
    private const string ALTERS_TABLE = '/^\s*alter\s+(?:online\s+|ignore\s+)?table\s+\S+/i';

    /**
     * The clauses of an ALTER TABLE that change a column: ADD or DROP a column, not an index,
     * a key or a constraint; MODIFY, CHANGE or RENAME; ALTER COLUMN. A storage setting such
     * as `SET (fillfactor = 70)` changes none.
     */
    private const string CHANGES_COLUMN = '/\b(?:add|drop)\b(?!\s+(?:index|key|constraint|primary|unique|foreign|fulltext|spatial|check|partition|trigger)\b)|\b(?:modify|change|rename)\b|\balter\s+(?:column\b|\S+\s+(?:set|drop|type)\b)/i';

    /**
     * Whether the node is a call that runs raw SQL: `DB::statement()`, `$connection->unprepared()`,
     * `DB::connection()->getPdo()->exec()`, `DB::update('ALTER TABLE ...')` and the like.
     */
    public function isCall(Node $node): bool
    {
        if (! $node instanceof StaticCall && ! $node instanceof MethodCall) {
            return false;
        }

        $method = strtolower(Ast::methodName($node) ?? '');

        return in_array($method, self::SQL_ONLY, true)
            || (in_array($method, self::SQL_TOO, true) && $this->isOnConnection($node));
    }

    /**
     * The statements of the call that may change the columns of a table; null for a call that
     * runs no SQL, such as `DB::table('posts')->update([...])`, or SQL that only reads or
     * writes rows. SQL the source does not spell out may change any table.
     */
    public function statement(StaticCall|MethodCall $call, KnownValues $values, SourceLocation $location): ?RunStatement
    {
        $argument = Ast::argument($call, 0, 'query');

        if ($argument === null || $argument instanceof Array_ || $argument instanceof Closure || $argument instanceof ArrowFunction) {
            return null;
        }

        $sql = $this->sql($argument, $values);

        // A method the query builder shares names what it does: SQL it cannot read is taken at its word.
        if ($sql === null) {
            return in_array(strtolower(Ast::methodName($call) ?? ''), self::SQL_ONLY, true) ? new RunStatement(null, $location) : null;
        }

        $changes = $this->columnChanges($sql);
        $opaque = array_any($changes, static fn(string $statement): bool => str_starts_with(ltrim($statement), self::UNKNOWN));

        return $changes === [] ? null : new RunStatement($opaque ? null : implode(";\n", $changes), $location);
    }

    /**
     * The SQL the expression gives, a part the source does not spell out standing as
     * {@see self::UNKNOWN}: the parts of a concatenation and of an interpolated string, and the
     * string `DB::raw()` wraps. Null when no part of it is known.
     */
    private function sql(Expr $expression, KnownValues $values): ?string
    {
        $sql = $this->parts($expression, $values);

        return trim($sql, self::UNKNOWN . " \t\n") === '' ? null : $sql;
    }

    private function parts(Expr $expression, KnownValues $values): string
    {
        $known = $values->string($expression);

        return match (true) {
            $known !== null => $known,
            $expression instanceof Concat => $this->parts($expression->left, $values) . $this->parts($expression->right, $values),
            $expression instanceof InterpolatedString => implode('', array_map(
                fn(Expr|InterpolatedStringPart $part): string => $part instanceof InterpolatedStringPart ? $part->value : $this->parts($part, $values),
                $expression->parts,
            )),
            $expression instanceof StaticCall && $this->isRaw($expression) => ($inner = Ast::argument($expression, 0, 'value')) === null ? self::UNKNOWN : $this->parts($inner, $values),
            default => self::UNKNOWN,
        };
    }

    private function isRaw(StaticCall $call): bool
    {
        return $call->class instanceof Name && in_array(strtolower(ltrim($call->class->toString(), '\\')), self::DB_FACADE, true)
            && strcasecmp(Ast::methodName($call) ?? '', 'raw') === 0;
    }

    /**
     * The statements of the SQL that may change the columns of a table, comments taken out,
     * and those whose opening the source does not spell out, which may. A `;` inside a quoted
     * string splits it too, which can only add a statement.
     *
     * @return list<string>
     */
    public function columnChanges(string $sql): array
    {
        // Comments may open a statement, and may hold any word.
        $code = preg_replace(['~/\*.*?\*/~s', '~(?:--|#)[^\n]*~'], ' ', $sql) ?? $sql;

        return array_values(array_filter(explode(';', $code), $this->changesColumns(...)));
    }

    /**
     * Whether one statement may change the columns of a table; one whose opening the source
     * does not spell out may.
     */
    private function changesColumns(string $statement): bool
    {
        if (str_starts_with(ltrim($statement), self::UNKNOWN) || preg_match(self::CHANGES_TABLE, $statement) === 1) {
            return true;
        }

        $clauses = preg_replace(self::ALTERS_TABLE, '', $statement, 1, $altered) ?? '';

        return $altered === 1 && preg_match(self::CHANGES_COLUMN, $clauses) === 1;
    }

    private function isOnConnection(StaticCall|MethodCall $call): bool
    {
        if ($call instanceof StaticCall) {
            return $call->class instanceof Name && in_array(strtolower(ltrim($call->class->toString(), '\\')), self::DB_FACADE, true);
        }

        $receiver = $call->var;

        return ($receiver instanceof StaticCall || $receiver instanceof MethodCall)
            && in_array(strtolower(Ast::methodName($receiver) ?? ''), self::CONNECTIONS, true);
    }
}
