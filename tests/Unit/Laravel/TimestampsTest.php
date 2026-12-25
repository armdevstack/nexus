<?php

declare(strict_types=1);

it('reads the timestamp columns a model sets when it is saved', function (array $sources, array|string $expected): void {
    $timestamps = readTimestamps($sources);

    expect($timestamps->doubt === null ? [$timestamps->createdAt, $timestamps->updatedAt] : "{$timestamps->doubt->location}: {$timestamps->doubt->reason}")->toBe($expected);
})->with('timestamps');

it('says when Eloquent sets each column', function (): void {
    expect(readTimestamps(['Post' => 'class Post extends Model {}'])->columns())->toBe(['created_at' => 'insert', 'updated_at' => 'insert and update'])
        ->and(readTimestamps(['Post' => "class Post extends Model\n{\n    public \$timestamps = false;\n}"])->columns())->toBe([]);
});
