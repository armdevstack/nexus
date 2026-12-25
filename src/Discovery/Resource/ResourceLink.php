<?php

declare(strict_types=1);

namespace Nexus\Discovery\Resource;

use Nexus\Graph\Confidence;
use Nexus\Graph\SourceLocation;

/**
 * What ties a resource to a model: how sure Nexus is, and where the tie is written.
 */
final readonly class ResourceLink
{
    /**
     * @param SourceLocation $location the attribute, the tag, the resource class Laravel names
     *                                 after the model, or the first place that creates the
     *                                 resource from the model
     */
    public function __construct(
        public Confidence $confidence,
        public SourceLocation $location,
    ) {}
}
