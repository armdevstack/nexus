<?php

declare(strict_types=1);

namespace Nexus\Impact;

use Nexus\Graph\SourceLocation;

/**
 * A view whose file changed.
 */
final readonly class ViewChange
{
    /**
     * @param string $view the name Laravel renders the view by, as in `posts.index`
     * @param SourceLocation $location the first changed line of its file
     */
    public function __construct(
        public string $view,
        public SourceLocation $location,
    ) {}

    /**
     * The change as the first step of a path, as in `view:posts.index`.
     */
    public function id(): string
    {
        return self::idOf($this->view);
    }

    /**
     * A view as a step of a path, as in `view:layouts.app`.
     */
    public static function idOf(string $view): string
    {
        return "view:{$view}";
    }
}
