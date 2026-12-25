<?php

declare(strict_types=1);

namespace Nexus\Php;

use PhpParser\Error;
use PhpParser\Node\Stmt;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\Parser;

/**
 * Parses PHP source into statements with every name resolved, those the inline `@var` tags
 * of its statements write included ({@see VarTagResolver}). A file it cannot read, a syntax
 * or compile error, and code nested past {@see NestingLimit::MAX_DEPTH} all end in
 * {@see UnparsableFile}, and a tree it gives up is freed without crashing PHP.
 */
final readonly class PhpFileParser
{
    private Parser $parser;

    private SyntaxTreeRelease $release;

    private DocCommentParser $docComments;

    /**
     * Parses for the newest PHP version php-parser supports, with a parser that frees the
     * half built tree of a syntax error ({@see ReleasingParser}).
     */
    public function __construct()
    {
        $this->release = new SyntaxTreeRelease();
        $this->parser = new ReleasingParser($this->release);
        $this->docComments = new DocCommentParser();
    }

    /**
     * @return list<Stmt> statements with every name resolved to its fully qualified form
     *
     * @throws UnparsableFile
     */
    public function parse(string $file): array
    {
        return $this->parsedFile($file)->statements;
    }

    /**
     * @return list<Stmt> statements with every name resolved to its fully qualified form
     *
     * @throws UnparsableFile
     */
    public function parseCode(string $code): array
    {
        return $this->parsed($code)->statements;
    }

    /**
     * The file parsed as {@see parsed()} parses its code.
     *
     * @throws UnparsableFile
     */
    public function parsedFile(string $file): ParsedCode
    {
        $code = is_readable($file) ? file_get_contents($file) : false;

        if ($code === false) {
            throw UnparsableFile::unreadable();
        }

        return $this->parsed($code);
    }

    /**
     * The statements of the code, every name resolved to its fully qualified form, with the
     * named declarations found on the way.
     *
     * @throws UnparsableFile
     */
    public function parsed(string $code): ParsedCode
    {
        try {
            $statements = $this->parser->parse($code) ?? [];
        } catch (Error $error) {
            throw UnparsableFile::syntaxError($error->getRawMessage(), $error->getStartLine());
        }

        $names = new NameResolver();
        $nesting = new NestingLimit();
        $declarations = new DeclarationCollector();

        try {
            $statements = new NodeTraverser($names, $nesting, $declarations, new VarTagResolver($names->getNameContext(), $this->docComments))->traverse($statements);
        } catch (Error $error) {
            $unparsable = UnparsableFile::compileError($error->getRawMessage(), $error->getStartLine());
            // The trace of the error holds the tree among the call arguments, and would free
            // it the usual way: the error goes first.
            unset($error);
            $this->release->release($statements);

            throw $unparsable;
        }

        $deepLine = $nesting->exceededAt();

        if ($deepLine !== null) {
            $this->release->release($statements);

            throw UnparsableFile::nestedTooDeep(NestingLimit::MAX_DEPTH, $deepLine);
        }

        return new ParsedCode(
            array_values(array_filter($statements, static fn(mixed $statement): bool => $statement instanceof Stmt)),
            $declarations->declarations(),
        );
    }
}
