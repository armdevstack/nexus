<?php

declare(strict_types=1);

namespace Nexus\Laravel;

/**
 * A config key the code reads.
 */
final readonly class ConfigRead
{
    /**
     * @param string $key the key in dot notation; for a key built at runtime, the text it
     *                    starts with, empty when none is written
     * @param bool $isPrefix whether the key is only the start of the key read
     * @param int $line the line of the read
     */
    public function __construct(
        public string $key,
        public bool $isPrefix,
        public int $line,
    ) {}

    /**
     * Whether a change to the value at the key changes what the read returns: the read and the
     * changed value are the same key, or one holds the other, as `app` holds `app.name`.
     */
    public function reads(string $changed): bool
    {
        if ($this->isPrefix) {
            return str_starts_with($changed, $this->key) || str_starts_with($this->key, "{$changed}.");
        }

        return $this->holds($changed) || str_starts_with($this->key, "{$changed}.");
    }

    /**
     * Whether the read returns the changed value whole or as part of what it returns, as
     * `config('mail')` holds `mail.from`, so the change surely changes what it returns. A read
     * inside a change, as `config('app.name')` inside a change to all of `app`, may return the
     * same.
     */
    public function holds(string $changed): bool
    {
        return ! $this->isPrefix && ($changed === $this->key || str_starts_with($changed, "{$this->key}."));
    }
}
