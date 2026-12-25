<?php

declare(strict_types=1);

namespace Nexus\Console\Mcp;

use Override;
use Symfony\Component\Console\Exception\LogicException;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\ConsoleSectionOutput;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * What a command run inside the server prints, kept apart as a terminal keeps it: the report
 * on standard output, the errors on the error output. Nothing reaches the real standard
 * output, which carries the messages of the protocol alone.
 */
final class CapturedOutput extends BufferedOutput implements ConsoleOutputInterface
{
    private OutputInterface $errors;

    /**
     * @var array<ConsoleSectionOutput>
     */
    private array $sections = [];

    /**
     * Starts with nothing printed, plain: no colours, which only a terminal reads.
     */
    public function __construct()
    {
        parent::__construct(self::VERBOSITY_NORMAL, false);

        $this->errors = new BufferedOutput(self::VERBOSITY_NORMAL, false);
    }

    /**
     * Where the command writes its errors.
     */
    #[Override]
    public function getErrorOutput(): OutputInterface
    {
        return $this->errors;
    }

    /**
     * Writes the errors elsewhere from now on.
     */
    #[Override]
    public function setErrorOutput(OutputInterface $error): void
    {
        $this->errors = $error;
    }

    /**
     * A part of the output a command rewrites in place, kept in memory like the rest.
     */
    #[Override]
    public function section(): ConsoleSectionOutput
    {
        $stream = fopen('php://memory', 'w');

        if ($stream === false) {
            throw new LogicException('PHP cannot keep a section of the output in memory.');
        }

        return new ConsoleSectionOutput($stream, $this->sections, $this->getVerbosity(), $this->isDecorated(), $this->getFormatter());
    }

    /**
     * The errors written so far, as text.
     */
    public function errors(): string
    {
        return $this->errors instanceof BufferedOutput ? $this->errors->fetch() : '';
    }
}
