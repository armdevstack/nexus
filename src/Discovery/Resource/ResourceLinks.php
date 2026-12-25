<?php

declare(strict_types=1);

namespace Nexus\Discovery\Resource;

use Nexus\Graph\Confidence;
use Nexus\Graph\SourceLocation;

/**
 * The ties between resources and models one collection finds, kept per resource and model:
 * the surest tie, and the first one found of that confidence. Also counts, per resource, the
 * places that create it from something Nexus cannot read.
 */
final class ResourceLinks
{
    /**
     * @var array<string, array<string, ResourceLink>> resource => model => link
     */
    private array $links = [];

    /**
     * @var array<string, int> resource => places that create it from something unread
     */
    private array $unread = [];

    /**
     * @var array<string, SourceLocation> resource => the first place that creates it from a
     *                                    query that picks columns of its own
     */
    private array $shaped = [];

    /**
     * Ties the resource to the model, unless an earlier tie is as sure or surer.
     */
    public function add(string $resource, string $model, Confidence $confidence, SourceLocation $location): void
    {
        $known = $this->links[$resource][$model] ?? null;

        if ($known === null || ($known->confidence === Confidence::Inferred && $confidence === Confidence::Certain)) {
            $this->links[$resource][$model] = new ResourceLink($confidence, $location);
        }
    }

    /**
     * A place that creates the resource: a certain tie to the model it is given, or one more
     * place Nexus cannot read when the source shows no model.
     */
    public function created(string $resource, ?string $model, SourceLocation $location, bool $shaped = false): void
    {
        if ($shaped) {
            $this->shaped[$resource] ??= $location;
        }

        if ($model === null) {
            $this->unread[$resource] = ($this->unread[$resource] ?? 0) + 1;

            return;
        }

        $this->add($resource, $model, Confidence::Certain, $location);
    }

    /**
     * @return array<string, ResourceLink> model => the tie of the resource to it, by model name
     */
    public function of(string $resource): array
    {
        $links = $this->links[$resource] ?? [];
        ksort($links, SORT_STRING);

        return $links;
    }

    /**
     * The first place that creates the resource from a query that picks or adds columns of its
     * own, such as `withCount()`; null when no place does.
     */
    public function shaped(string $resource): ?SourceLocation
    {
        return $this->shaped[$resource] ?? null;
    }

    /**
     * How many places create the resource from something Nexus cannot read.
     */
    public function unread(string $resource): int
    {
        return $this->unread[$resource] ?? 0;
    }
}
