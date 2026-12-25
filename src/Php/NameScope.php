<?php

declare(strict_types=1);

namespace Nexus\Php;

use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\GroupUse;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\Node\Stmt\Use_;
use PhpParser\Node\UseItem;
use PhpParser\NodeFinder;

/**
 * The namespace and the class imports of the part of a PHP file that declares a class, to
 * resolve a class name a doc comment writes, as PHP resolves one written in code.
 */
final readonly class NameScope
{
    /**
     * @param string $namespace the namespace, empty for the global one
     * @param array<string, string> $imports lowercase alias => the class it imports
     */
    public function __construct(
        public string $namespace = '',
        public array $imports = [],
    ) {}

    /**
     * Reads the scope of the namespace that holds the class: its name and its `use`
     * statements for classes, group uses included; the global scope of the file when it
     * declares no namespace.
     *
     * @param list<Stmt> $statements the statements of the file
     */
    public static function around(array $statements, ClassLike $class): self
    {
        $namespace = array_find(
            new NodeFinder()->findInstanceOf($statements, Namespace_::class),
            static fn(Namespace_ $namespace): bool => $namespace->getStartLine() <= $class->getStartLine() && $class->getEndLine() <= $namespace->getEndLine(),
        );
        $imports = [];

        foreach ($namespace->stmts ?? $statements as $statement) {
            foreach (self::imported($statement) as $alias => $name) {
                $imports[strtolower($alias)] = $name;
            }
        }

        return new self($namespace?->name?->toString() ?? '', $imports);
    }

    /**
     * The fully qualified class a name written in the scope stands for: a name that starts
     * with a backslash names that class, one whose first part is imported goes through the
     * import, any other lives in the namespace.
     */
    public function resolve(string $name): string
    {
        if (str_starts_with($name, '\\')) {
            return ltrim($name, '\\');
        }

        $parts = explode('\\', $name, 2);
        $imported = $this->imports[strtolower($parts[0])] ?? null;
        $rest = $parts[1] ?? null;

        if ($imported !== null) {
            return $rest === null ? $imported : "{$imported}\\{$rest}";
        }

        return $this->namespace === '' ? $name : "{$this->namespace}\\{$name}";
    }

    /**
     * @return array<string, string> alias => class, for the classes a `use` statement imports
     */
    private static function imported(Stmt $statement): array
    {
        $prefix = $statement instanceof GroupUse ? "{$statement->prefix->toString()}\\" : '';
        $type = $statement instanceof Use_ || $statement instanceof GroupUse ? $statement->type : null;
        $imports = [];

        foreach ($statement instanceof Use_ || $statement instanceof GroupUse ? $statement->uses : [] as $use) {
            // A group may mix classes with functions and constants, each item then naming its own.
            if (self::importsClass($type, $use)) {
                $imports[$use->getAlias()->toString()] = $prefix . $use->name->toString();
            }
        }

        return $imports;
    }

    private static function importsClass(?int $type, UseItem $use): bool
    {
        return ($type === Use_::TYPE_UNKNOWN ? $use->type : $type) === Use_::TYPE_NORMAL;
    }
}
