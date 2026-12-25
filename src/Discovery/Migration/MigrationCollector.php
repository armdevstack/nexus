<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration;

use Nexus\Analysis\AnalysisContext;
use Nexus\Analysis\Collector;
use Nexus\Discovery\Migration\Schema\DatabaseSchema;
use Nexus\Discovery\Migration\Schema\Table;
use Nexus\Graph\Confidence;
use Nexus\Graph\Edge;
use Nexus\Graph\EdgeKind;
use Nexus\Graph\Node;
use Nexus\Graph\NodeId;
use Nexus\Graph\NodeKind;
use Nexus\Php\UnparsableFile;
use Override;

/**
 * Replays the project's migrations into the final database schema and adds it to the graph:
 * a node for each migration, table and column, the migrations that create and alter each
 * table, and the foreign keys between columns.
 */
final readonly class MigrationCollector implements Collector
{
    /**
     * @param MigrationFinder $finder lists the migration files in the order Laravel runs them
     * @param MigrationParser $parser reads each file into the schema changes it makes
     */
    public function __construct(
        private MigrationFinder $finder,
        private MigrationParser $parser,
    ) {}

    /**
     * The source of its diagnostics, such as the notice for a Blueprint method Nexus does not
     * know.
     */
    #[Override]
    public function name(): string
    {
        return 'migrations';
    }

    /**
     * False: migrations are parsed and replayed in memory, never run.
     */
    #[Override]
    public function runsProjectCode(): bool
    {
        return false;
    }

    /**
     * Replays the migrations in order and adds the schema they leave to the graph, with the
     * columns they dropped or renamed. A file that does not parse is reported and skipped; a
     * table no migration creates, and a foreign key whose referenced column no migration
     * defines, are reported too.
     */
    #[Override]
    public function collect(AnalysisContext $context): void
    {
        $schema = new DatabaseSchema();
        $diagnostics = $context->diagnostics->scope($this->name());

        foreach ($this->finder->find($context->project, $diagnostics) as $file) {
            try {
                $changes = $this->parser->parse($file, $context->classes, $diagnostics);
            } catch (UnparsableFile $exception) {
                $diagnostics->notice($exception->getMessage(), $file->location($exception->sourceLine));
                // A migration Nexus cannot read may change any table.
                $schema->leaveUnread($file->location($exception->sourceLine));

                continue;
            }

            $context->graph->addNode(new Node(NodeId::migration($file->name), NodeKind::Migration, $file->name, [], $file->location(1)));

            foreach ($changes as $change) {
                $change->applyTo($schema, $diagnostics);
            }
        }

        foreach ($schema->tables() as $table) {
            $this->addTable($table, $context);
        }

        foreach ($schema->tables() as $table) {
            $this->addForeignKeys($table, $context);
        }
    }

    private function addTable(Table $table, AnalysisContext $context): void
    {
        $unread = $table->unread();

        $tableId = NodeId::table($table->name());
        $context->graph->addNode(new Node(
            $tableId,
            NodeKind::Table,
            $table->name(),
            ['created_by' => $table->createdBy, 'unread' => $unread === null ? null : (string) $unread],
            $table->location,
        ));

        $this->linkMigrations($table, $tableId, $context);

        foreach ($table->columns() as $column) {
            $columnId = NodeId::column($table->name(), $column->name);
            $context->graph->addNode(new Node(
                $columnId,
                NodeKind::Column,
                "{$table->name()}.{$column->name}",
                ['name' => $column->name, 'type' => $column->type, 'nullable' => $column->nullable, 'unread' => $column->unread === null ? null : (string) $column->unread],
                $column->location,
            ));
            $context->graph->addEdge(new Edge($tableId, $columnId, EdgeKind::HasColumn, Confidence::Certain, $column->location));
        }

        foreach ($table->droppedColumns() as $column) {
            $columnId = NodeId::droppedColumn($table->name(), $column->name);
            $context->graph->addNode(new Node(
                $columnId,
                NodeKind::DroppedColumn,
                "{$table->name()}.{$column->name}",
                ['name' => $column->name, 'renamed_to' => $column->renamedTo, 'unread' => $column->unread === null ? null : (string) $column->unread],
                $column->location,
            ));
            $context->graph->addEdge(new Edge($tableId, $columnId, EdgeKind::HadColumn, Confidence::Certain, $column->location));
        }
    }

    private function linkMigrations(Table $table, NodeId $tableId, AnalysisContext $context): void
    {
        foreach ($table->alteredBy() as $migration) {
            $context->graph->addEdge(new Edge(NodeId::migration($migration), $tableId, EdgeKind::Alters, Confidence::Certain));
        }

        if ($table->createdBy === null) {
            $context->diagnostics->notice(
                $this->name(),
                "Table {$table->name()} is altered by migrations, but no migration creates it.",
                $table->location,
            );

            return;
        }

        $context->graph->addEdge(new Edge(
            NodeId::migration($table->createdBy),
            $tableId,
            EdgeKind::Creates,
            Confidence::Certain,
            $table->location,
        ));
    }

    private function addForeignKeys(Table $table, AnalysisContext $context): void
    {
        foreach ($table->foreignKeys() as $foreignKey) {
            $source = NodeId::column($table->name(), $foreignKey->column);
            $target = NodeId::column($foreignKey->referencedTable, $foreignKey->referencedColumn);

            if (! $context->graph->hasNode($source)) {
                continue;
            }

            if (! $context->graph->hasNode($target)) {
                $context->diagnostics->notice(
                    $this->name(),
                    "Foreign key {$table->name()}.{$foreignKey->column} references "
                        . "{$foreignKey->referencedTable}.{$foreignKey->referencedColumn}, which no migration defines.",
                    $foreignKey->location,
                );

                continue;
            }

            $context->graph->addEdge(new Edge($source, $target, EdgeKind::References, $foreignKey->confidence, $foreignKey->location));
        }
    }
}
