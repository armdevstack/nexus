<?php

declare(strict_types=1);

use Nexus\Benchmark\ReportNotes;

it('words a note on a commit by the project and the start of its hash', function (): void {
    expect(ReportNotes::commit('blog', '0123456789abcdef', 'TypeError: broken'))->toBe('blog 0123456789 TypeError: broken')
        ->and(ReportNotes::shallow('blog'))->toBe('blog is a shallow clone, so a full clone may replay other commits. Fetch its whole history: git fetch --unshallow');
});
