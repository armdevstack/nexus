<?php

declare(strict_types=1);

namespace Nexus\Php;

use PhpParser\Node;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\GroupUse;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\Node\Stmt\Use_;
use PhpParser\NodeTraverser;
use PhpParser\PrettyPrinter\Standard;

/**
 * Reads the shape of PHP source, to compare two versions of a file by what their code does.
 */
final readonly class ShapeReader
{
    private Standard $printer;

    /**
     * Prints code with php-parser's standard printer, so two versions that differ only in
     * comments or layout print alike.
     */
    public function __construct(
        private PhpFileParser $parser,
    ) {
        $this->printer = new Standard();
    }

    /**
     * @return FileShape|null null for source that does not parse
     */
    public function read(string $source): ?FileShape
    {
        try {
            $statements = $this->withoutComments($this->parser->parseCode($source));
        } catch (UnparsableFile) {
            return null;
        }

        $classes = [];
        $outside = [];
        $this->collect($statements, $classes, $outside);

        return new FileShape($classes, implode("\n", $outside));
    }

    /**
     * @param array<Stmt> $statements
     * @param array<string, ClassShape> $classes
     * @param list<string> $outside
     */
    private function collect(array $statements, array &$classes, array &$outside): void
    {
        foreach ($statements as $statement) {
            if ($statement instanceof Namespace_) {
                $this->collect($statement->stmts, $classes, $outside);
            } elseif ($statement instanceof ClassLike && $statement->namespacedName !== null) {
                $name = $statement->namespacedName->toString();
                $classes[strtolower($name)] = ClassShape::fromNode($statement, $name, $this->printer);
            } elseif (! $statement instanceof Use_ && ! $statement instanceof GroupUse) {
                $outside[] = $this->printer->prettyPrint([$statement]);
            }
        }
    }

    /**
     * @param list<Stmt> $statements
     *
     * @return list<Stmt>
     */
    private function withoutComments(array $statements): array
    {
        return array_values(array_filter(
            new NodeTraverser(new CommentRemover())->traverse($statements),
            static fn(Node $node): bool => $node instanceof Stmt,
        ));
    }
}
