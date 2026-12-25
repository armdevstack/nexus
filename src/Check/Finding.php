<?php

declare(strict_types=1);

namespace Nexus\Check;

use Nexus\Graph\SourceLocation;

/**
 * A place where the project breaks a rule that a check enforces, with the line that makes it a
 * problem.
 */
final readonly class Finding
{
    /**
     * @param string $check the name of the check that found it
     * @param string $subject what the finding is about, named without lines or wording, such
     *                        as `posts.summary App\Models\Post::summary()`: it stays the same
     *                        when the code around it moves or a message is worded anew, so a
     *                        baseline knows the finding again
     * @param SourceLocation $location where to fix it, such as the accessor
     * @param SourceLocation|null $evidence the line that makes it a problem, such as the
     *                                      migration line that makes the column nullable
     */
    public function __construct(
        public string $check,
        public string $subject,
        public string $message,
        public SourceLocation $location,
        public ?SourceLocation $evidence = null,
    ) {}

    /**
     * Orders findings by file, line number, check and message. Two findings with the same key
     * are the same finding, which {@see Checker} reports once.
     */
    public function sortKey(): string
    {
        return implode("\0", [
            $this->location->file,
            // Padded, so that line 9 sorts before line 10.
            sprintf('%010d', $this->location->line),
            $this->check,
            $this->message,
        ]);
    }
}
