<?php

declare(strict_types=1);

namespace Nexus\Laravel;

/**
 * A view the code renders.
 */
final readonly class ViewRender
{
    /**
     * @param string $name the name of the view as Laravel looks it up; for a name built at
     *                     runtime, the text it starts with, empty when none is written
     * @param bool $isPrefix whether the name is only the start of the name rendered
     * @param int $line the line of the render
     * @param bool $isOneOf whether the code renders this view or another one it names, as
     *                      `View::first()` or a condition chooses
     */
    public function __construct(
        public string $name,
        public bool $isPrefix,
        public int $line,
        public bool $isOneOf = false,
    ) {}

    /**
     * The same render at another line, as when the Blade it is in starts lower in its file.
     */
    public function withLine(int $line): self
    {
        return new self($this->name, $this->isPrefix, $line, $this->isOneOf);
    }

    /**
     * Whether the code can render the view: it names it, or builds a name that starts as the
     * view's does.
     */
    public function renders(string $view): bool
    {
        return $this->isPrefix ? str_starts_with($view, $this->name) : $this->name === $view;
    }

    /**
     * Whether the code names the view in full and no other, so it renders that view whenever
     * it runs.
     */
    public function names(string $view): bool
    {
        return ! $this->isPrefix && ! $this->isOneOf && $this->name === $view;
    }
}
