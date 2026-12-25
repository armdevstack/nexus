<?php

declare(strict_types=1);

namespace Nexus\Impact;

use Nexus\Graph\Graph;
use Nexus\Graph\SourceLocation;
use Nexus\Laravel\ViewNames;
use Nexus\Laravel\ViewText;
use Nexus\Php\ClassIndex;
use Override;

/**
 * Places a change to a view file on the view, unless the view writes the same: only its Blade
 * comments changed, or how the whitespace of its HTML is laid out.
 */
final readonly class ViewFileChanges implements FileChanges
{
    /**
     * @param ViewNames $names names the view of a file
     * @param ViewText $text tells what a version of the view writes
     */
    public function __construct(
        private ViewNames $names,
        private ViewText $text,
    ) {}

    /**
     * @return ChangeSet|null a change of the view at the first changed line; none when it writes
     *                        the same; null for a file that is not a view
     */
    #[Override]
    public function changes(FileVersions $file, ClassIndex $classes, Graph $graph): ?ChangeSet
    {
        $view = $this->names->ofPath($file->path);

        if ($view === null) {
            return null;
        }

        if ($file->before !== '' && $this->text->shown($file->path, $file->before) === $this->text->shown($file->path, $file->after)) {
            return new ChangeSet();
        }

        return new ChangeSet(views: [new ViewChange($view, new SourceLocation($file->path, $file->firstChange))]);
    }
}
