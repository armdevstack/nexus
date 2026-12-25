<?php

declare(strict_types=1);

namespace Nexus\Benchmark;

use Generator;
use XMLReader;

/**
 * Reads the JUnit XML log that PHPUnit and Pest write with `--log-junit`: every test case with
 * its class, its name and data set, the file of its class and how it ended. The log is read
 * element by element, without loading anything from the network.
 */
final readonly class JUnitLog
{
    private const string ROOT = 'testsuites';

    /**
     * @param string $root the directory the tests ran in, which the absolute paths PHPUnit
     *                     writes are read relative to
     *
     * @throws BacktestFailed when the file is missing or is not a JUnit log
     */
    public function read(string $file, string $root): TestRun
    {
        // Opened as a file rather than a URI, which libxml would decode: `%2F` would name another path.
        $stream = is_file($file) && is_readable($file) ? fopen($file, 'rb') : false;

        if ($stream === false) {
            throw BacktestFailed::unreadableLog($file, 'it is not a readable file.');
        }

        $real = realpath($root);
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();

        try {
            $tests = $this->tests($this->elements(XMLReader::fromStream($stream, null, LIBXML_NONET), $file), ($real === false ? $root : $real) . '/');
            $error = libxml_get_last_error();

            if ($error !== false) {
                throw BacktestFailed::unreadableLog($file, trim($error->message) . '.');
            }
        } finally {
            fclose($stream);
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return new TestRun($tests);
    }

    /**
     * A test case ends as it passed unless it holds a failure or an error, or, short of those,
     * says it was skipped. Each test suite names the file of its class, or lies in one that does.
     *
     * @param Generator<string, XMLReader> $elements
     *
     * @return list<RanTest>
     *
     * @throws BacktestFailed
     */
    private function tests(Generator $elements, string $root): array
    {
        $files = [];
        $tests = [];
        $case = null;
        $outcome = TestOutcome::Passed;

        foreach ($elements as $tag => $element) {
            if ($tag === 'testsuite') {
                $files[] = $this->path($element->getAttribute('file'), $root) ?? $this->innermost($files);
            } elseif ($tag === '/testsuite') {
                array_pop($files);
            } elseif ($tag === 'testcase') {
                $case = new RanTest((string) $element->getAttribute('class'), (string) $element->getAttribute('name'), $this->innermost($files), TestOutcome::Passed);
                $outcome = TestOutcome::Passed;
            } elseif ($tag === 'failure' || $tag === 'error') {
                $outcome = TestOutcome::Failed;
            } elseif ($tag === 'skipped' && $outcome === TestOutcome::Passed) {
                $outcome = TestOutcome::Skipped;
            } elseif ($tag === '/testcase' && $case !== null) {
                $tests[] = new RanTest($case->class, $case->name, $case->file, $outcome);
                $case = null;
            }
        }

        return $tests;
    }

    /**
     * @return Generator<string, XMLReader> the reader at each element, keyed by its name, and at
     *                                      each closing tag, keyed by `/` and its name; an empty
     *                                      element gives both
     *
     * @throws BacktestFailed when the root element is not the one of a JUnit log
     */
    private function elements(XMLReader $reader, string $file): Generator
    {
        $root = true;

        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT && $root && $reader->localName !== self::ROOT) {
                throw BacktestFailed::unreadableLog($file, 'its root element is not <' . self::ROOT . '>.');
            }

            if ($reader->nodeType === XMLReader::ELEMENT) {
                $root = false;
                $empty = $reader->isEmptyElement;

                yield $reader->localName => $reader;

                if ($empty) {
                    yield "/{$reader->localName}" => $reader;
                }
            } elseif ($reader->nodeType === XMLReader::END_ELEMENT) {
                yield "/{$reader->localName}" => $reader;
            }
        }
    }

    /**
     * @param string $root with a trailing slash
     *
     * @return string|null the file relative to the project, which PHPUnit writes absolute and
     *                     Pest relative; null when the suite names none, or one outside the
     *                     project
     */
    private function path(?string $file, string $root): ?string
    {
        if ($file === null || $file === '') {
            return null;
        }

        if (! str_starts_with($file, '/')) {
            return $file;
        }

        return str_starts_with($file, $root) ? substr($file, strlen($root)) : null;
    }

    /**
     * @param list<string|null> $files the file of each test suite the reader is in, outermost
     *                                 first
     */
    private function innermost(array $files): ?string
    {
        return $files === [] ? null : $files[count($files) - 1];
    }
}
