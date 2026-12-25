<?php

declare(strict_types=1);

namespace Nexus\Php;

use Override;
use PhpParser\Error;
use PhpParser\ErrorHandler;
use PhpParser\Lexer;
use PhpParser\Lexer\Emulative;
use PhpParser\Parser\Php8;
use PhpParser\PhpVersion;
use SplObjectStorage;

/**
 * The parser for the newest PHP version, except that a syntax error leaves the half built tree
 * neither in the parser, where the next parse would free it the usual way, nor in the trace of
 * the error. A tree nested tens of thousands of levels deep, such as `$a[0][0]…` followed by
 * an error, would crash PHP then; it is released one node at a time instead
 * ({@see SyntaxTreeRelease}).
 */
final class ReleasingParser extends Php8
{
    /**
     * Reads the tokens with the lexer of the running PHP when it is the newest version
     * php-parser supports, else with one that emulates that version.
     *
     * @param SyntaxTreeRelease $release frees the half built tree a syntax error leaves
     */
    public function __construct(
        private readonly SyntaxTreeRelease $release,
    ) {
        $version = PhpVersion::getNewestSupported();

        parent::__construct($version->isHostVersion() ? new Lexer() : new Emulative($version), $version);

        $this->semStack = [];
    }

    /**
     * Parses as php-parser does. On a syntax error it frees the half built tree one node at a
     * time and throws the error again, without the trace that may hold part of the tree.
     *
     * @throws Error on a syntax error, unless `$errorHandler` collects errors instead
     */
    #[Override]
    public function parse(string $code, ?ErrorHandler $errorHandler = null): ?array
    {
        try {
            return parent::parse($code, $errorHandler);
        } catch (Error $error) {
            // Some errors are raised with a node among the call arguments, which the trace
            // keeps: the same error is thrown again without that trace.
            $traceless = new Error($error->getRawMessage(), $error->getAttributes());
            unset($error);
            $state = [
                $this->semStack,
                $this->semValue,
                $this->nodesIn($this->createdArrays),
                $this->nodesIn($this->parenthesizedArrowFunctions),
            ];
            $this->semStack = [];
            $this->semValue = null;
            $this->createdArrays = null;
            $this->parenthesizedArrowFunctions = null;
            $this->release->release($state);

            throw $traceless;
        }
    }

    /**
     * @template TNode of object
     * @template TData
     *
     * @param SplObjectStorage<TNode, TData>|null $nodes
     *
     * @return list<TNode>
     */
    private function nodesIn(?SplObjectStorage $nodes): array
    {
        return $nodes === null ? [] : iterator_to_array($nodes, false);
    }
}
