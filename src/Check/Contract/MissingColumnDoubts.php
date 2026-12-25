<?php

declare(strict_types=1);

namespace Nexus\Check\Contract;

use Nexus\Analysis\AnalysisResult;
use Nexus\Analysis\ModelTable;
use Nexus\Diagnostics\Doubt;
use Nexus\Graph\Node;
use Nexus\Laravel\AttributeAccess;
use Nexus\Laravel\AttributeHandling;
use Nexus\Laravel\Eloquent;

/**
 * Tells why a column a model needs and its replayed table lacks may not break the model, so
 * that a check notes it instead of reporting: the table may not be the model's, may have
 * columns the replay does not know, or the model may not use the column the way Eloquent does.
 */
final readonly class MissingColumnDoubts
{
    /**
     * @param Eloquent $eloquent tells whether the table of the model is in doubt
     * @param AttributeHandling $handling tells whether the model uses the column the way
     *                                    Nexus follows
     */
    public function __construct(
        private Eloquent $eloquent,
        private AttributeHandling $handling,
    ) {}

    /**
     * Why the missing column may not break the model: the table name first, then what the
     * replay could not read of the table, then the way the model works; null when it breaks.
     *
     * @param AttributeAccess $access how the model uses the missing column
     */
    public function of(AnalysisResult $analysis, Node $model, ModelTable $table, AttributeAccess $access): ?Doubt
    {
        return $this->eloquent->table($analysis->classes, $model->label)->doubt
            ?? $table->doubt($model->location)
            ?? $this->handling->doubt($analysis->classes, $model->label, $access);
    }
}
