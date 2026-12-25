<?php

declare(strict_types=1);

namespace Nexus\Coverage;

use Generator;
use XMLReader;

/**
 * Reads the XML that `phpunit --coverage-xml` writes, element by element, so a report of any
 * size takes little memory, and without loading anything from the network.
 */
final readonly class CoverageXml
{
    private const string SCHEMA = 'https://schema.phpunit.de/coverage/1.0';

    /**
     * Reads the index.xml of the report in the directory: the source directory where the tests
     * ran, the id of every test, and each covered file with the href of its own report.
     *
     * @throws UnreadableCoverage when the directory holds no readable index.xml, or it is not a
     *                            PHPUnit XML coverage report
     */
    public function index(string $directory): ReportIndex
    {
        $file = $this->indexFile($directory);

        if (! $this->hasIndex($directory)) {
            throw UnreadableCoverage::missingIndex($directory);
        }

        $source = null;
        $tests = [];
        $files = [];
        $directories = [];

        foreach ($this->elements($file) as $tag => $reader) {
            if ($tag === 'project') {
                $source = $reader->getAttribute('source');
            } elseif ($tag === 'test') {
                $tests[] = (string) $reader->getAttribute('name');
            } elseif ($tag === 'directory' && ! $reader->isEmptyElement) {
                $directories[] = trim((string) $reader->getAttribute('name'), '/');
            } elseif ($tag === '/directory') {
                array_pop($directories);
            } elseif ($tag === 'file') {
                $files[] = new ReportedFile($this->path([...$directories, (string) $reader->getAttribute('name')]), (string) $reader->getAttribute('href'));
            }
        }

        return new ReportIndex($source ?? throw UnreadableCoverage::malformed($file, 'it names no source directory.'), $tests, $files);
    }

    /**
     * Whether the directory holds the readable index.xml that every report starts from.
     */
    public function hasIndex(string $directory): bool
    {
        $file = $this->indexFile($directory);

        return is_file($file) && is_readable($file);
    }

    /**
     * Reads the report of one covered file: the first and last line of each method of its
     * classes and traits, and the ids of the tests that ran each line.
     *
     * @throws UnreadableCoverage when the file is not a readable PHPUnit XML coverage report
     */
    public function file(string $file): FileReport
    {
        $methods = [];
        $lines = [];
        $ids = [];
        $unit = null;
        $line = null;

        foreach ($this->elements($file) as $tag => $reader) {
            if ($tag === 'class' || $tag === 'trait') {
                $unit = (string) $reader->getAttribute('name');
            } elseif ($tag === '/class' || $tag === '/trait') {
                $unit = null;
            } elseif ($tag === 'method' && $unit !== null) {
                $methods[$unit][(string) $reader->getAttribute('name')] = [(int) $reader->getAttribute('start'), (int) $reader->getAttribute('end')];
            } elseif ($tag === 'line') {
                $line = (int) $reader->getAttribute('nr');
            } elseif ($tag === 'covered' && $line !== null) {
                $id = (string) $reader->getAttribute('by');
                $lines[$line][] = $ids[$id] ??= $id;
            }
        }

        return new FileReport($methods, $lines);
    }

    private function indexFile(string $directory): string
    {
        return "{$directory}/index.xml";
    }

    /**
     * @param list<string> $parts
     */
    private function path(array $parts): string
    {
        return implode('/', array_filter($parts, static fn(string $part): bool => $part !== ''));
    }

    /**
     * @return Generator<string, XMLReader> the reader at each element, keyed by its name, and at
     *                                      each closing tag, keyed by `/` and its name
     *
     * @throws UnreadableCoverage
     */
    private function elements(string $file): Generator
    {
        // Opened as a file rather than a URI, which libxml would decode: `%2F` would name another path.
        $stream = is_file($file) && is_readable($file) ? fopen($file, 'rb') : false;

        if ($stream === false) {
            throw UnreadableCoverage::malformed($file, 'it is not a readable file.');
        }

        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();

        try {
            yield from $this->walk(XMLReader::fromStream($stream, null, LIBXML_NONET), $file);
            $error = libxml_get_last_error();

            if ($error !== false) {
                throw UnreadableCoverage::malformed($file, trim($error->message) . '.');
            }
        } finally {
            fclose($stream);
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /**
     * @return Generator<string, XMLReader>
     *
     * @throws UnreadableCoverage
     */
    private function walk(XMLReader $reader, string $file): Generator
    {
        $moved = $reader->read();
        $root = true;

        while ($moved) {
            if ($reader->nodeType === XMLReader::ELEMENT && $root && $reader->namespaceURI !== self::SCHEMA) {
                throw UnreadableCoverage::malformed($file, 'its root element is not in the ' . self::SCHEMA . ' namespace.');
            }

            // The report repeats the source token by token; skipping it saves most of the work.
            if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'source') {
                $moved = $reader->next();

                continue;
            }

            if ($reader->nodeType === XMLReader::ELEMENT || $reader->nodeType === XMLReader::END_ELEMENT) {
                $root = false;

                yield ($reader->nodeType === XMLReader::END_ELEMENT ? '/' : '') . $reader->localName => $reader;
            }

            $moved = $reader->read();
        }
    }
}
