<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Diagnostics\Doubt;
use Nexus\Graph\SourceLocation;

/**
 * The casts of a model as far as its source tells them: the cast getCasts() gives each
 * attribute, the casts mergeCasts() may add at runtime, the attributes whose cast Nexus cannot
 * read, and why any cast may escape it.
 */
final readonly class ModelCasts
{
    /**
     * @param array<string, string> $casts attribute => the cast getCasts() gives it, the
     *                                     `$casts` property merged with what casts() returns,
     *                                     as ensureCastsAreStringValues() leaves it, such as
     *                                     `datetime`, `decimal:2` or a class; a cast whose
     *                                     arguments the source does not spell out, such as
     *                                     `AsCollection::of(Tag::class)`, is its class alone
     * @param array<string, list<string>> $merged attribute => the casts mergeCasts() calls may
     *                                            add at runtime, any of which may apply
     * @param array<string, SourceLocation> $unreadable attribute => the line of a cast whose
     *                                                  value the source does not spell out
     * @param Doubt|null $doubt why any attribute may have a cast Nexus cannot see; null when
     *                         the source settles them
     * @param array<string, SourceLocation> $locations attribute => the entry that names a cast
     *                                                 of it last, readable or not: in
     *                                                 `$casts`, in what casts() returns, or
     *                                                 in an array given to mergeCasts()
     * @param array<string, string> $declaredBy attribute => the class or trait whose code
     *                                          holds that entry
     */
    public function __construct(
        public array $casts = [],
        public array $merged = [],
        public array $unreadable = [],
        public ?Doubt $doubt = null,
        public array $locations = [],
        public array $declaredBy = [],
    ) {}

    /**
     * @return list<string> every cast that may apply when the attribute is read: the one
     *                      getCasts() gives it, then those mergeCasts() may add
     */
    public function of(string $attribute): array
    {
        $cast = $this->casts[$attribute] ?? null;

        return [...($cast === null ? [] : [$cast]), ...$this->merged[$attribute] ?? []];
    }

    /**
     * @return list<string> every name the casts give as their class or as an argument, which
     *                      may be a class too, such as both in
     *                      `AsEnumCollection:App\Enums\Status`; whether each is a class is
     *                      for the caller to tell
     */
    public function names(): array
    {
        $names = [];

        foreach ([...array_values($this->casts), ...array_merge(...array_values($this->merged))] as $cast) {
            [$class, $arguments] = array_pad(explode(':', $cast, 2), 2, '');
            array_push($names, $class, ...array_filter(explode(',', $arguments), static fn(string $argument): bool => $argument !== ''));
        }

        return array_values(array_unique($names));
    }

    /**
     * Why Nexus cannot tell every cast of the model: casts it cannot see at all, or the first
     * entry whose cast it cannot read; null when it can tell them all.
     *
     * @param string $model the model the casts are of, for the sentence
     */
    public function anyDoubt(string $model): ?Doubt
    {
        $unreadable = array_key_first($this->unreadable);

        return $this->doubt ?? ($unreadable === null ? null : $this->doubtFor($unreadable, $model));
    }

    /**
     * Why Nexus cannot tell the casts of the attribute: casts it cannot see at all, or an
     * entry for the attribute whose cast it cannot read; null when it can.
     *
     * @param string $model the model the casts are of, for the sentence
     */
    public function doubtFor(string $attribute, string $model): ?Doubt
    {
        $unreadable = $this->unreadable[$attribute] ?? null;

        return $this->doubt ?? ($unreadable === null ? null : new Doubt(
            "Cannot read the cast {$model} gives {$attribute}: Nexus reads a string, a class or an array of those.",
            $unreadable,
        ));
    }

    /**
     * These casts, then later ones, as array_merge() joins them: a later cast of an attribute,
     * readable or not, replaces an earlier one, and so does its entry. The casts mergeCasts()
     * may add are kept from both, and so is the first doubt.
     */
    public function followedBy(self $later): self
    {
        $merged = $this->merged;

        foreach ($later->merged as $attribute => $casts) {
            $merged[$attribute] = [...$merged[$attribute] ?? [], ...$casts];
        }

        return new self(
            array_merge(array_diff_key($this->casts, $later->unreadable), $later->casts),
            $merged,
            array_merge(array_diff_key($this->unreadable, $later->casts), $later->unreadable),
            $this->doubt ?? $later->doubt,
            array_merge($this->locations, $later->locations),
            array_merge($this->declaredBy, $later->declaredBy),
        );
    }
}
