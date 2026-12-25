<?php

declare(strict_types=1);

namespace Nexus\Coverage;

use Nexus\Php\PhpFileParser;
use Nexus\Php\UnparsableFile;
use PhpParser\NodeTraverser;

/**
 * Reads the descriptions of the tests in a Pest file from its source, without running it.
 */
final readonly class PestNames
{
    /**
     * @param PhpFileParser $parser parses a test file without running it
     */
    public function __construct(
        private PhpFileParser $parser,
    ) {}

    /**
     * @return array<string, string> the method Pest declares for each test => its description
     *
     * @throws UnparsableFile
     */
    public function inFile(string $file): array
    {
        $calls = new PestCalls();
        new NodeTraverser($calls)->traverse($this->parser->parse($file));

        return $calls->descriptions();
    }
}
