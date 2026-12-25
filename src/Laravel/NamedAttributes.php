<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Diagnostics\Doubt;

/**
 * The attributes code names, as far as the source tells: those a model lets fill() set or
 * gives a default, or those an API resource reads from what it wraps.
 */
final readonly class NamedAttributes
{
    /**
     * @param array<string, NamedAttribute> $names attribute => where it is listed, such as
     *                                              an entry of `$fillable` or a
     *                                              mergeFillable() call, which may add it at
     *                                              runtime
     * @param Doubt|null $doubt why the code may name attributes Nexus cannot see; null when
     *                         the source settles them
     * @param bool $mayRemove whether the doubt may also take named attributes away, as a
     *                        fillable() call that replaces the list does, rather than only
     *                        add others
     */
    public function __construct(
        public array $names = [],
        public ?Doubt $doubt = null,
        public bool $mayRemove = false,
    ) {}

    /**
     * The columns the attributes go to: a JSON path such as `options->theme` goes to
     * `options`.
     *
     * @return list<string>
     */
    public function columns(): array
    {
        return array_values(array_unique(array_map(static fn(NamedAttribute $name): string => $name->column(), $this->names)));
    }

    /**
     * The columns none of the attributes goes to, which an attribute Nexus cannot see may go
     * to.
     *
     * @template TColumn
     *
     * @param array<string, TColumn> $columns by name
     *
     * @return array<string, TColumn>
     */
    public function unlisted(array $columns): array
    {
        return array_diff_key($columns, array_flip($this->columns()));
    }

    /**
     * These attributes, then the later ones not among them, with the first doubt; a doubt
     * that may take attributes away comes first, since it decides more.
     */
    public function followedBy(self $later): self
    {
        return new self(
            $this->names + $later->names,
            $this->mayRemove || ! $later->mayRemove ? $this->doubt ?? $later->doubt : $later->doubt,
            $this->mayRemove || $later->mayRemove,
        );
    }
}
