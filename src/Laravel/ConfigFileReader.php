<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\CommentRemover;
use Nexus\Php\PhpFileParser;
use Nexus\Php\UnparsableFile;
use PhpParser\Node;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\GroupUse;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\Stmt\Use_;
use PhpParser\NodeTraverser;
use PhpParser\PrettyPrinter\Standard;

/**
 * Reads the values a config file sets, as Laravel loads them: the array the file returns,
 * each value at its key in dot notation, without running the file.
 */
final readonly class ConfigFileReader
{
    /**
     * Where Laravel keeps config files.
     */
    private const string DIRECTORY = 'config/';

    private Standard $printer;

    /**
     * @param PhpFileParser $parser parses each version of the file
     */
    public function __construct(
        private PhpFileParser $parser,
    ) {
        $this->printer = new Standard();
    }

    /**
     * The key Laravel loads a file of the project as, as LoadConfiguration names it:
     * `config/app.php` is `app`, and `config/services/mail.php` is `services.mail`.
     *
     * @param string $path relative to the project
     *
     * @return string|null null for a file that is not a config file
     */
    public function key(string $path): ?string
    {
        if (! str_starts_with($path, self::DIRECTORY) || ! str_ends_with($path, '.php')) {
            return null;
        }

        return str_replace('/', '.', substr($path, strlen(self::DIRECTORY), -strlen('.php')));
    }

    /**
     * @param string $key the key of the file, as {@see key()} gives it
     *
     * @return ConfigValues|null null for code that does not parse or returns nothing
     */
    public function read(string $code, string $key): ?ConfigValues
    {
        try {
            $statements = new NodeTraverser(new CommentRemover())->traverse($this->parser->parseCode($code));
        } catch (UnparsableFile) {
            return null;
        }

        $statements = array_values(array_filter($statements, static fn(Node $node): bool => $node instanceof Stmt && ! self::isImport($node)));
        $return = array_find($statements, static fn(Stmt $statement): bool => $statement instanceof Return_ && $statement->expr !== null);

        if (! $return instanceof Return_ || $return->expr === null) {
            return null;
        }

        $other = array_values(array_filter($statements, static fn(Stmt $statement): bool => $statement !== $return));

        return new ConfigValues($this->values($return->expr, $key), array_map(fn(Stmt $statement): string => $this->printer->prettyPrint([$statement]), $other));
    }

    /**
     * @return array<string, ConfigValue> an array with written keys as its values, each at its
     *                                    own key; any other value as one
     */
    private function values(Expr $value, string $key): array
    {
        $keys = $value instanceof Array_ && $value->items !== [] ? $this->keys($value) : null;

        if ($keys === null) {
            return [$key => new ConfigValue($key, $this->printer->prettyPrintExpr($value), $value->getStartLine())];
        }

        $values = [];

        foreach ($value->items as $index => $item) {
            $values = [...$values, ...$this->values($item->value, "{$key}.{$keys[$index]}")];
        }

        return $values;
    }

    /**
     * @return list<string>|null the written key of each item; null for a list, a spread or a
     *                           key computed at runtime, which make the array one value
     */
    private function keys(Array_ $array): ?array
    {
        $keys = [];

        foreach ($array->items as $item) {
            $key = $this->itemKey($item);

            if ($key === null) {
                return null;
            }

            $keys[] = $key;
        }

        return $keys;
    }

    private function itemKey(ArrayItem $item): ?string
    {
        return match (true) {
            $item->unpack => null,
            $item->key instanceof String_, $item->key instanceof Int_ => (string) $item->key->value,
            default => null,
        };
    }

    /**
     * Whether the statement only imports names, which the parser has resolved in every name
     * already.
     */
    private static function isImport(Stmt $statement): bool
    {
        return $statement instanceof Use_ || $statement instanceof GroupUse;
    }
}
