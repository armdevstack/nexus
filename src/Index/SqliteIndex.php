<?php

declare(strict_types=1);

namespace Nexus\Index;

use Closure;
use JsonException;
use Nexus\Graph\Confidence;
use Nexus\Graph\DanglingEdge;
use Nexus\Graph\Edge;
use Nexus\Graph\EdgeKind;
use Nexus\Graph\Graph;
use Nexus\Graph\Node;
use Nexus\Graph\NodeId;
use Nexus\Graph\NodeKind;
use Nexus\Graph\SourceLocation;
use Override;
use PDO;
use PDOException;
use PDOStatement;

/**
 * Stores the graph in a SQLite file, in the `meta`, `nodes` and `edges` tables the README
 * documents, so that it can also be queried directly with `sqlite3`.
 *
 * @phpstan-import-type Attributes from Node
 */
final readonly class SqliteIndex implements Index
{
    private const string SCHEMA_VERSION = '1';

    private const string SCHEMA = <<<'SQL'
        CREATE TABLE meta (
            key TEXT PRIMARY KEY,
            value TEXT NOT NULL
        );
        CREATE TABLE nodes (
            id TEXT PRIMARY KEY,
            kind TEXT NOT NULL,
            label TEXT NOT NULL,
            attributes TEXT NOT NULL,
            file TEXT,
            line INTEGER
        );
        CREATE TABLE edges (
            source TEXT NOT NULL,
            target TEXT NOT NULL,
            kind TEXT NOT NULL,
            confidence TEXT NOT NULL,
            file TEXT,
            line INTEGER,
            PRIMARY KEY (source, kind, target)
        );
        CREATE INDEX nodes_by_kind ON nodes (kind);
        CREATE INDEX edges_by_target ON edges (target);
        SQL;

    private const array SIDE_FILES = ['-journal', '-wal', '-shm'];

    private const int JSON_FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR;

    /**
     * Writes a temporary file and moves it over the index, so a failed write keeps the previous index.
     */
    #[Override]
    public function write(Graph $graph, string $path, array $metadata = []): void
    {
        $this->prepareDirectory(dirname($path));
        $temporary = $path . '.' . bin2hex(random_bytes(6)) . '.tmp';

        try {
            $this->writeDatabase($temporary, $graph, ['schema_version' => self::SCHEMA_VERSION] + $metadata);
        } catch (PDOException|JsonException $exception) {
            $this->remove($temporary);

            throw IndexFailed::storage($path, $exception);
        }

        $this->replace($temporary, $path);
    }

    /**
     * Reads back the graph after checking the schema version the index records.
     *
     * @throws IndexFailed when the file is missing, has another schema version, cannot be read
     *                     by SQLite, or holds a value or an edge Nexus never writes
     */
    #[Override]
    public function read(string $path): Graph
    {
        if (! is_file($path)) {
            throw IndexFailed::missing($path);
        }

        try {
            $database = $this->connect($path);
            $this->assertCompatible($database, $path);

            return $this->readGraph($database, $path);
        } catch (PDOException $exception) {
            throw IndexFailed::storage($path, $exception);
        } catch (DanglingEdge $exception) {
            throw IndexFailed::corrupted($path, $exception->getMessage());
        }
    }

    private function prepareDirectory(string $directory): void
    {
        if (is_dir($directory)) {
            return;
        }

        [$created, $warning] = $this->quietly(static fn(): bool => mkdir($directory, 0o755, true));

        if (! $created && ! is_dir($directory)) {
            throw IndexFailed::cannotCreateDirectory($directory, $warning);
        }
    }

    /**
     * Runs a file system call without letting PHP print its warning, which would land in the
     * middle of a report on standard output.
     *
     * @template T
     *
     * @param Closure(): T $operation
     *
     * @return array{T, string|null} what the call returned, and the warning it gave, if any
     */
    private function quietly(Closure $operation): array
    {
        $warning = null;
        set_error_handler(static function (int $severity, string $message) use (&$warning): bool {
            $warning = $message;

            return true;
        });

        try {
            $result = $operation();
        } finally {
            restore_error_handler();
        }

        return [$result, $warning];
    }

    /**
     * @param array<string, string> $metadata
     *
     * @throws PDOException
     * @throws JsonException
     */
    private function writeDatabase(string $file, Graph $graph, array $metadata): void
    {
        $database = $this->connect($file);
        $database->beginTransaction();
        $database->exec(self::SCHEMA);
        $this->writeMetadata($database, $metadata);
        $this->writeNodes($database, $graph);
        $this->writeEdges($database, $graph);
        $database->commit();
    }

    private function replace(string $temporary, string $path): void
    {
        foreach (self::SIDE_FILES as $suffix) {
            $this->remove($path . $suffix);
        }

        [$renamed, $warning] = is_dir($path) ? [false, 'Is a directory'] : $this->quietly(static fn(): bool => rename($temporary, $path));

        if (! $renamed) {
            $this->remove($temporary);

            throw IndexFailed::cannotReplace($path, $warning);
        }
    }

    private function remove(string $file): void
    {
        if (is_file($file)) {
            $this->quietly(static fn(): bool => unlink($file));
        }
    }

    private function connect(string $path): PDO
    {
        return new PDO('sqlite:' . $path, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }

    /**
     * @param array<string, string> $metadata
     */
    private function writeMetadata(PDO $database, array $metadata): void
    {
        $statement = $database->prepare('INSERT INTO meta (key, value) VALUES (?, ?)');

        foreach ($metadata as $key => $value) {
            $statement->execute([$key, $value]);
        }
    }

    private function writeNodes(PDO $database, Graph $graph): void
    {
        $statement = $database->prepare(
            'INSERT INTO nodes (id, kind, label, attributes, file, line) VALUES (?, ?, ?, ?, ?, ?)',
        );

        foreach ($graph->nodes() as $node) {
            $statement->execute([
                $node->id->value,
                $node->kind->value,
                $node->label,
                json_encode($node->attributes, self::JSON_FLAGS),
                $node->location?->file,
                $node->location?->line,
            ]);
        }
    }

    private function writeEdges(PDO $database, Graph $graph): void
    {
        $statement = $database->prepare(
            'INSERT INTO edges (source, target, kind, confidence, file, line) VALUES (?, ?, ?, ?, ?, ?)',
        );

        foreach ($graph->edges() as $edge) {
            $statement->execute([
                $edge->source->value,
                $edge->target->value,
                $edge->kind->value,
                $edge->confidence->value,
                $edge->evidence?->file,
                $edge->evidence?->line,
            ]);
        }
    }

    private function assertCompatible(PDO $database, string $path): void
    {
        $statement = $database->prepare('SELECT value FROM meta WHERE key = ?');
        $statement->execute(['schema_version']);
        $version = $statement->fetchColumn();

        if ($version !== self::SCHEMA_VERSION) {
            throw IndexFailed::incompatible($path, is_string($version) ? $version : 'unknown');
        }
    }

    private function readGraph(PDO $database, string $path): Graph
    {
        $graph = new Graph();

        foreach ($this->rows($database, 'SELECT id, kind, label, attributes, file, line FROM nodes ORDER BY id') as $row) {
            $graph->addNode(new Node(
                NodeId::fromString($this->text($row, 'id', $path)),
                $this->enum(NodeKind::class, $row, 'kind', $path),
                $this->text($row, 'label', $path),
                $this->attributes($this->text($row, 'attributes', $path), $path),
                $this->location($row),
            ));
        }

        $edges = 'SELECT source, target, kind, confidence, file, line FROM edges ORDER BY source, kind, target';

        foreach ($this->rows($database, $edges) as $row) {
            $graph->addEdge(new Edge(
                NodeId::fromString($this->text($row, 'source', $path)),
                NodeId::fromString($this->text($row, 'target', $path)),
                $this->enum(EdgeKind::class, $row, 'kind', $path),
                $this->enum(Confidence::class, $row, 'confidence', $path),
                $this->location($row),
            ));
        }

        return $graph;
    }

    /**
     * @return iterable<array<mixed>>
     */
    private function rows(PDO $database, string $sql): iterable
    {
        $statement = $database->query($sql, PDO::FETCH_ASSOC);

        if (! $statement instanceof PDOStatement) {
            return [];
        }

        foreach ($statement as $row) {
            if (is_array($row)) {
                yield $row;
            }
        }
    }

    /**
     * @param array<mixed> $row
     */
    private function text(array $row, string $column, string $path): string
    {
        $value = $row[$column] ?? null;

        if (! is_string($value)) {
            throw IndexFailed::corrupted($path, "column {$column} is not text.");
        }

        return $value;
    }

    /**
     * @template T of NodeKind|EdgeKind|Confidence
     *
     * @param class-string<T> $enum
     * @param array<mixed> $row
     *
     * @return T
     */
    private function enum(string $enum, array $row, string $column, string $path): NodeKind|EdgeKind|Confidence
    {
        $value = $this->text($row, $column, $path);

        return $enum::tryFrom($value) ?? throw IndexFailed::corrupted($path, "unknown {$column} \"{$value}\".");
    }

    /**
     * @param array<mixed> $row
     */
    private function location(array $row): ?SourceLocation
    {
        $file = $row['file'] ?? null;
        $line = $row['line'] ?? null;

        if (! is_string($file) || ! is_int($line)) {
            return null;
        }

        return new SourceLocation($file, $line);
    }

    /**
     * @return Attributes
     */
    private function attributes(string $json, string $path): array
    {
        try {
            $decoded = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw IndexFailed::corrupted($path, $exception->getMessage());
        }

        if (! is_array($decoded)) {
            throw IndexFailed::corrupted($path, 'node attributes are not an object.');
        }

        $attributes = [];

        foreach ($decoded as $key => $value) {
            $attributes[(string) $key] = $this->attributeValue($value, $path);
        }

        return $attributes;
    }

    /**
     * @return bool|int|float|string|list<string>|null
     */
    private function attributeValue(mixed $value, string $path): bool|int|float|string|array|null
    {
        if ($value === null || is_scalar($value)) {
            return $value;
        }

        if (is_array($value) && array_is_list($value) && array_filter($value, is_string(...)) === $value) {
            return $value;
        }

        throw IndexFailed::corrupted($path, 'a node attribute has an unsupported value.');
    }
}
