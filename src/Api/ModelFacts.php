<?php

declare(strict_types=1);

namespace Nexus\Api;

use Nexus\Analysis\ModelTable;
use Nexus\Graph\SourceLocation;
use Nexus\Laravel\KeyCast;
use Nexus\Laravel\ModelCasts;
use Nexus\Laravel\ModelSoftDeletes;
use Nexus\Laravel\ModelTimestamps;
use Nexus\Laravel\ProjectDatabase;

/**
 * What decides the JSON of the attributes of a model, read once for all of them: its casts,
 * the key and its cast, the timestamp and soft delete columns, its table as the migrations
 * leave it, and the database of the connection it queries.
 */
final readonly class ModelFacts
{
    /**
     * @param string $model the model class
     * @param SourceLocation|null $location where the source declares the model
     * @param string $keyName the attribute of the key, which getCasts() may cast
     * @param ModelTable|null $table the table, with its columns; null when no migration
     *                               creates it
     * @param ProjectDatabase $database the driver of the connection the model queries, or why
     *                                  Nexus cannot tell it
     */
    public function __construct(
        public string $model,
        public ?SourceLocation $location,
        public ModelCasts $casts,
        public string $keyName,
        public KeyCast $key,
        public ModelTimestamps $timestamps,
        public ModelSoftDeletes $softDeletes,
        public ?ModelTable $table,
        public ProjectDatabase $database,
    ) {}
}
