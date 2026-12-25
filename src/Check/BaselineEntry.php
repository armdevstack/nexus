<?php

declare(strict_types=1);

namespace Nexus\Check;

/**
 * Findings a baseline accepts: those of one check in one file about one subject, and how many
 * of them. Neither a line nor a message is part of it, so the entry holds while the code
 * around it moves.
 */
final readonly class BaselineEntry
{
    /**
     * @param string $check the name of the check
     * @param string $file the file of the findings, relative to the project root, with `/`
     * @param string $subject what the findings are about, as {@see Finding::$subject} names it
     * @param int $count how many such findings are accepted, at least one
     */
    public function __construct(
        public string $check,
        public string $file,
        public string $subject,
        public int $count = 1,
    ) {}

    /**
     * The entry that accepts the finding once.
     */
    public static function of(Finding $finding): self
    {
        return new self($finding->check, $finding->location->file, $finding->subject);
    }

    /**
     * The same findings, accepted the given number of times.
     */
    public function withCount(int $count): self
    {
        return new self($this->check, $this->file, $this->subject, $count);
    }

    /**
     * What the entry and the findings it accepts share, and what orders the entries of a
     * baseline: the file, the check and the subject.
     */
    public function key(): string
    {
        return implode("\0", [$this->file, $this->check, $this->subject]);
    }
}
