<?php

declare(strict_types=1);

namespace Nexus\Benchmark;

use Nexus\Php\ClassIndex;
use PhpParser\Error;
use PhpParser\Node;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\EnumCase;
use PhpParser\Node\Stmt\GroupUse;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\Node\Stmt\Nop;
use PhpParser\Node\Stmt\Property;
use PhpParser\Node\Stmt\Use_;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\Parser;
use PhpParser\ParserFactory;

/**
 * Finds the methods and the bodies of classes, traits, interfaces and enums a commit changed
 * by comparing the syntax trees of both versions of each file in git.
 */
final readonly class Oracle
{
    private Parser $parser;

    /**
     * Parses both versions of each file for the newest PHP version php-parser supports.
     */
    public function __construct()
    {
        $this->parser = new ParserFactory()->createForNewestSupportedVersion();
    }

    /**
     * @param ClassIndex $classes the classes, traits, interfaces and enums Nexus indexed,
     *                          which bound what is compared
     *
     * @throws BacktestFailed
     */
    public function changes(GitHistory $history, string $commit, ClassIndex $classes): OracleChanges
    {
        $changes = new OracleChanges();

        foreach ($history->changedFiles($commit) as $file) {
            if ($file->status !== 'D' && str_ends_with($file->path, '.php')) {
                $changes = $changes->plus($this->fileChanges($history, $commit, $file, $classes));
            }
        }

        return $changes;
    }

    /**
     * @throws BacktestFailed
     */
    private function fileChanges(GitHistory $history, string $commit, ChangedFile $file, ClassIndex $classes): OracleChanges
    {
        $after = $this->read($history->show($commit, $file->path));
        $before = $file->status === 'A' ? new FileTrees([], '') : $this->read($history->show("{$commit}^", $file->path));

        if ($after === null || $before === null) {
            return new OracleChanges(phpFiles: 1);
        }

        $methods = [];
        $bodies = [];

        foreach ($after->classes as $name => $class) {
            if ($classes->declaration($name) === null) {
                continue;
            }

            $earlier = $before->classes[$name] ?? null;
            $methods += $this->changedMethods($name, $class, $earlier);
            $bodies += $this->changedBody($name, $class, $earlier, $before->outside !== $after->outside);
        }

        return new OracleChanges($methods, $bodies, 1);
    }

    /**
     * @return array<string, true> "class::method" for each method with a body added or changed
     */
    private function changedMethods(string $name, ClassTrees $class, ?ClassTrees $earlier): array
    {
        $changed = [];

        foreach ($class->changedFrom($earlier) as $method) {
            if (! isset($class->bodiless[$method])) {
                $changed["{$name}::{$method}"] = true;
            }
        }

        return $changed;
    }

    /**
     * @return array<string, true> the class, trait, interface or enum, when it is new, its
     *                             declaration or other members changed, a method without a
     *                             body was added or changed, a method was removed or the code
     *                             outside classes changed
     */
    private function changedBody(string $name, ClassTrees $class, ?ClassTrees $earlier, bool $outsideChanged): array
    {
        $changed = $earlier === null
            || $earlier->body !== $class->body
            || array_any($class->changedFrom($earlier), static fn(string $method): bool => isset($class->bodiless[$method]))
            || array_diff_key($earlier->methods, $class->methods) !== []
            || $outsideChanged;

        return $changed ? [$name => true] : [];
    }

    /**
     * @return FileTrees|null null for code that does not parse
     */
    private function read(string $code): ?FileTrees
    {
        try {
            $statements = new NodeTraverser(new NameResolver())->traverse($this->parser->parse($code) ?? []);
        } catch (Error) {
            return null;
        }

        $classes = [];
        $outside = [];

        foreach ($this->topLevel($statements) as $statement) {
            if ($statement instanceof ClassLike && $statement->namespacedName !== null) {
                $classes[strtolower($statement->namespacedName->toString())] = $this->classTrees($statement);
            } elseif (! $statement instanceof Use_ && ! $statement instanceof GroupUse) {
                $outside[] = $this->tree($statement);
            }
        }

        return new FileTrees($classes, implode("\n", $outside));
    }

    /**
     * @param array<Node> $statements
     *
     * @return list<Stmt> the statements of the file, those inside namespaces included
     */
    private function topLevel(array $statements): array
    {
        $topLevel = [];

        foreach ($statements as $statement) {
            if ($statement instanceof Namespace_) {
                $topLevel = [...$topLevel, ...$this->topLevel($statement->stmts)];
            } elseif ($statement instanceof Stmt && ! $statement instanceof Nop) {
                $topLevel[] = $statement;
            }
        }

        return $topLevel;
    }

    private function classTrees(ClassLike $class): ClassTrees
    {
        $methods = [];
        $bodiless = [];
        $members = [];
        $ordered = [];

        foreach ($class->stmts as $statement) {
            if ($statement instanceof ClassMethod && $statement->name->toLowerString() !== '__construct') {
                $methods[$statement->name->toLowerString()] = $this->tree($statement);

                if ($statement->stmts === null) {
                    $bodiless[$statement->name->toLowerString()] = true;
                }
            } elseif ($statement instanceof Property || $statement instanceof EnumCase) {
                $ordered[] = $this->tree($statement);
            } elseif (! $statement instanceof Nop) {
                $members[] = $this->tree($statement);
            }
        }

        // Constants, traits and the constructor in any order; properties and enum cases in
        // theirs, which json_encode() and cases() follow. The constructor sets up every
        // object, so it is body, and so is a method without a body, whose signature binds
        // every class that implements it.
        sort($members, SORT_STRING);
        $declaration = $this->tree([$class->getType(), array_diff_key(get_object_vars($class), ['stmts' => true])]);

        return new ClassTrees($methods, implode("\n", [$declaration, ...$members, ...$ordered]), $bodiless);
    }

    /**
     * @return string the tree without positions or comments, which php-parser keeps as
     *                attributes rather than sub-nodes, and without the empty statements that
     *                hold a comment closing a block
     */
    private function tree(mixed $value): string
    {
        return serialize($this->plain($value));
    }

    private function plain(mixed $value): mixed
    {
        if ($value instanceof Node) {
            return ['@' => $value->getType(), ...array_map($this->plain(...), get_object_vars($value))];
        }

        if (! is_array($value)) {
            return $value;
        }

        return array_map($this->plain(...), array_values(array_filter($value, static fn(mixed $item): bool => ! $item instanceof Nop)));
    }
}
