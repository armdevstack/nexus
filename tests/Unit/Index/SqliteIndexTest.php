<?php

declare(strict_types=1);

use Nexus\Graph\Graph;
use Nexus\Graph\Node;
use Nexus\Graph\NodeId;
use Nexus\Graph\NodeKind;
use Nexus\Index\IndexFailed;
use Nexus\Index\SqliteIndex;

beforeEach(function (): void {
    $this->directory = temporaryDirectory();
});

afterEach(function (): void {
    removeDirectory($this->directory);
});

it('restores exactly the graph it stored', function (): void {
    $graph = collectInto('blog', migrationCollector(), modelCollector(), routeCollector())->graph;
    $path = "{$this->directory}/.nexus/index.sqlite";

    new SqliteIndex()->write($graph, $path, ['nexus_version' => 'test']);
    $restored = new SqliteIndex()->read($path);

    expect($restored->nodes())->toEqual($graph->nodes())
        ->and($restored->edges())->toEqual($graph->edges());
});

it('replaces an older index instead of appending to it', function (): void {
    $graph = collectInto('blog', migrationCollector())->graph;
    $path = "{$this->directory}/index.sqlite";

    new SqliteIndex()->write($graph, $path);
    new SqliteIndex()->write($graph, $path);

    expect(new SqliteIndex()->read($path)->nodes())->toHaveCount(count($graph->nodes()));
});

it('refuses an index written with another schema version', function (): void {
    $path = "{$this->directory}/index.sqlite";
    $database = new PDO("sqlite:{$path}");
    $database->exec("CREATE TABLE meta (key TEXT PRIMARY KEY, value TEXT NOT NULL); INSERT INTO meta VALUES ('schema_version', '0');");

    new SqliteIndex()->read($path);
})->throws(IndexFailed::class, 'has schema version 0');

it('explains how to create a missing index', function (): void {
    new SqliteIndex()->read("{$this->directory}/missing.sqlite");
})->throws(IndexFailed::class, 'Run `nexus analyze` first.');

it('leaves no temporary or journal files next to the index', function (): void {
    $path = "{$this->directory}/index.sqlite";
    touch("{$path}-journal");
    touch("{$path}-wal");

    new SqliteIndex()->write(collectInto('blog', migrationCollector())->graph, $path);

    expect(array_values(array_diff(scandir($this->directory) ?: [], ['.', '..'])))->toBe(['index.sqlite']);
});

it('keeps the previous index when a new one cannot be written', function (): void {
    $graph = collectInto('blog', migrationCollector())->graph;
    $path = "{$this->directory}/index.sqlite";
    new SqliteIndex()->write($graph, $path);
    chmod($this->directory, 0o555);

    try {
        expect(static fn() => new SqliteIndex()->write(new Graph(), $path))->toThrow(IndexFailed::class);
    } finally {
        chmod($this->directory, 0o755);
    }

    expect(new SqliteIndex()->read($path)->nodes())->toHaveCount(count($graph->nodes()));
});

it('stores text that is not valid UTF-8 instead of failing', function (): void {
    $graph = new Graph();
    $graph->addNode(new Node(NodeId::table("caf\xE9"), NodeKind::Table, "caf\xE9", ['created_by' => "caf\xE9"]));
    $path = "{$this->directory}/index.sqlite";

    new SqliteIndex()->write($graph, $path);

    expect(new SqliteIndex()->read($path)->nodes()[0]->attributes)->toBe(['created_by' => "caf\u{FFFD}"]);
});

it('reports an index with unknown kinds or dangling edges as corrupted', function (string $sql): void {
    $path = "{$this->directory}/index.sqlite";
    new SqliteIndex()->write(new Graph(), $path);
    new PDO("sqlite:{$path}")->exec($sql);

    expect(static fn() => new SqliteIndex()->read($path))->toThrow(IndexFailed::class, 'is corrupted');
})->with([
    'unknown node kind' => ["INSERT INTO nodes VALUES ('event:x', 'event', 'x', '{}', NULL, NULL)"],
    'unknown confidence' => ["INSERT INTO nodes VALUES ('table:a', 'table', 'a', '{}', NULL, NULL); INSERT INTO edges VALUES ('table:a', 'table:a', 'has_column', 'maybe', NULL, NULL)"],
    'dangling edge' => ["INSERT INTO edges VALUES ('table:a', 'column:a.id', 'has_column', 'certain', NULL, NULL)"],
]);

it('says why the file system refused the index, instead of printing a warning', function (): void {
    $file = "{$this->directory}/occupied";
    touch($file);
    mkdir("{$this->directory}/index.sqlite");

    expect(static fn() => new SqliteIndex()->write(new Graph(), "{$file}/nexus/index.sqlite"))
        ->toThrow(IndexFailed::class, "Cannot create the index directory {$file}/nexus: Not a directory.")
        ->and(fn() => new SqliteIndex()->write(new Graph(), "{$this->directory}/index.sqlite"))
        ->toThrow(IndexFailed::class, "Cannot replace the existing index {$this->directory}/index.sqlite: Is a directory.")
        ->and(glob("{$this->directory}/*.tmp"))->toBe([]);
});
