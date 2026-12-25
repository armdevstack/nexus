<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration;

use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Graph\SourceLocation;
use Nexus\Php\ClassIndex;
use Nexus\Php\StatementBudget;
use PhpParser\Node;
use PhpParser\Node\Stmt\Class_;

/**
 * The migration being parsed and what parsing it may consult or report.
 */
final readonly class MigrationContext
{
    /**
     * @param Class_ $class the migration class, whose helper methods may take the blueprint
     * @param ClassIndex $classes the project classes, where a model the migration names is read
     * @param StatementBudget $budget the statements `up()` may still run through its loops and
     *                                helper methods
     * @param UnreadLog $unread where a notice that may hide a change of columns was first
     *                          reported since the parser last asked, for the parser to mark
     *                          the table of the statement
     */
    public function __construct(
        public MigrationFile $file,
        public Class_ $class,
        public ClassIndex $classes,
        public DiagnosticScope $diagnostics,
        public StatementBudget $budget,
        public UnreadLog $unread,
    ) {}

    /**
     * The line of the migration file where the node starts.
     */
    public function location(Node $node): SourceLocation
    {
        return $this->file->location($node->getStartLine());
    }

    /**
     * Reports a notice at the line where the node starts, such as a blueprint callback that
     * cannot be read from the source, and keeps the line as one left unread.
     */
    public function notice(string $message, Node $node): void
    {
        $this->diagnostics->notice($message, $this->location($node));
        $this->unread->note($this->location($node));
    }
}
