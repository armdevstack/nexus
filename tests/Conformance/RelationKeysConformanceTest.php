<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOneOrMany;

it('joins the relation by the keys Eloquent gives it, querying the one in the table of the related model', function (array $sources, string $method, array $read, array $eloquent): void {
    $post = conformanceModel($sources, 'RelationKeys');
    $relation = withRealDatabase('', static fn(): mixed => $post->{$method}());
    $keys = match (true) {
        $relation instanceof BelongsTo => ['foreign key' => $relation->getForeignKeyName(), 'owner key' => $relation->getOwnerKeyName()],
        $relation instanceof HasOneOrMany => ['foreign key' => $relation->getForeignKeyName(), 'local key' => $relation->getLocalKeyName()],
        default => throw new LogicException("{$method}() makes no relation whose keys Nexus reads."),
    };
    $told = array_filter($read, is_string(...));
    // The key the query of the relation names: the owner key of a BelongsTo, the foreign key of a HasOne or HasMany.
    $queried = $relation instanceof BelongsTo ? 'owner key' : 'foreign key';
    $qualified = static fn(): string => $relation instanceof BelongsTo ? $relation->getQualifiedOwnerKeyName() : $relation->getQualifiedForeignKeyName();

    expect($keys)->toBe($eloquent)
        ->and(array_intersect_key($keys, $told))->toBe($told)
        ->and(isset($told[$queried]) ? $qualified() : null)->toBe(isset($told[$queried]) ? "{$relation->getRelated()->getTable()}.{$told[$queried]}" : null);
})->with('relation keys');
