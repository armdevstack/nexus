<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Doctrine\Inflector\Inflector;
use Doctrine\Inflector\InflectorFactory;

/**
 * Mirrors Illuminate\Support\Str and Illuminate\Support\Pluralizer, so names guessed here
 * match the names Laravel itself uses at runtime.
 */
final readonly class Naming
{
    private const array UNCOUNTABLE = ['recommended', 'related'];

    private Inflector $inflector;

    /**
     * Builds Doctrine's English inflector, the one Laravel's Pluralizer uses by default.
     */
    public function __construct()
    {
        $this->inflector = InflectorFactory::create()->build();
    }

    /**
     * The table Model::getTable() derives when the model names none: the class basename in
     * snake case with its last word in the plural, `order_items` for OrderItem. A pivot model
     * keeps the whole basename in the singular, `post_tag` for PostTag.
     */
    public function tableForModel(string $class, bool $isPivot = false): string
    {
        $basename = $this->basename($class);

        // Pivot::getTable() falls back to the singular form, Model::getTable() to the plural one.
        if ($isPivot) {
            return $this->snake($this->singular($basename));
        }

        return $this->snake($this->pluralStudly($basename));
    }

    /**
     * The table ForeignIdColumnDefinition::constrained() points a column at when it is given
     * none: the column name up to its last `_id`, or `_` and the other referenced column, in
     * the plural, `users` for `user_id`. A name without that ending is made plural whole.
     *
     * @param string $referencedColumn the column of the other table the key points at
     */
    public function tableForForeignKey(string $column, string $referencedColumn = 'id'): string
    {
        $suffix = '_' . $referencedColumn;
        $position = strrpos($column, $suffix);
        $base = $position === false ? $column : substr($column, 0, $position);

        return $this->plural($base);
    }

    /**
     * The column Model::getForeignKey() names for other tables to point at the model: the
     * class basename in snake case, `_` and the model's key, `order_item_id` for OrderItem.
     *
     * @param string $primaryKey the key name of the model, as Model::getKeyName() gives it
     */
    public function foreignKeyForModel(string $class, string $primaryKey = 'id'): string
    {
        return $this->snake($this->basename($class)) . '_' . $primaryKey;
    }

    /**
     * The constraint name Blueprint::foreign() generates when none is given.
     *
     * @param list<string> $columns
     */
    public function foreignKeyName(string $table, array $columns): string
    {
        return str_replace(['-', '.'], '_', strtolower($table . '_' . implode('_', $columns) . '_foreign'));
    }

    /**
     * Str::plural(): the English plural, in the case of the word given. A word Laravel holds
     * uncountable, or one that does not end in a letter or a digit, stays as it is.
     */
    public function plural(string $value): string
    {
        if ($this->isUncountable($value) || preg_match('/^(.*)[A-Za-z0-9\x{0080}-\x{FFFF}]$/u', $value) !== 1) {
            return $value;
        }

        return $this->matchCase($this->inflector->pluralize($value), $value);
    }

    /**
     * Str::singular(): the English singular, in the case of the word given.
     */
    public function singular(string $value): string
    {
        return $this->matchCase($this->inflector->singularize($value), $value);
    }

    /**
     * Str::snake() with its default `_`: the words of a studly or spaced name in lowercase,
     * joined by underscores, `order_item` for OrderItem.
     */
    public function snake(string $value): string
    {
        if (ctype_lower($value)) {
            return $value;
        }

        $words = preg_replace('/\s+/u', '', ucwords($value)) ?? $value;
        $snake = preg_replace('/(.)(?=[A-Z])/u', '$1_', $words) ?? $words;

        return mb_strtolower($snake, 'UTF-8');
    }

    /**
     * Str::studly(): the words of a snake, kebab or spaced name, each with its first letter in
     * upper case, joined, `PublishedAt` for published_at.
     */
    public function studly(string $value): string
    {
        $words = preg_split('/\s+/u', str_replace(['-', '_'], ' ', $value), -1, PREG_SPLIT_NO_EMPTY);

        // preg_split() fails only on a name that is not valid UTF-8, which no method can match.
        return $words === false ? $value : implode('', array_map(static fn(string $word): string => mb_ucfirst($word, 'UTF-8'), $words));
    }

    /**
     * Str::camel(): the studly name with its first letter in lower case, `publishedAt` for
     * published_at.
     */
    public function camel(string $value): string
    {
        return mb_lcfirst($this->studly($value), 'UTF-8');
    }

    private function pluralStudly(string $value): string
    {
        $parts = preg_split('/(.)(?=[A-Z])/u', $value, -1, PREG_SPLIT_DELIM_CAPTURE);

        if ($parts === false) {
            return $this->plural($value);
        }

        $lastWord = (string) array_pop($parts);

        return implode('', $parts) . $this->plural($lastWord);
    }

    private function basename(string $class): string
    {
        return basename(str_replace('\\', '/', $class));
    }

    private function isUncountable(string $value): bool
    {
        return in_array(strtolower($value), self::UNCOUNTABLE, true);
    }

    private function matchCase(string $value, string $comparison): string
    {
        $transformations = [
            static fn(string $text): string => mb_strtolower($text),
            static fn(string $text): string => mb_strtoupper($text),
            ucfirst(...),
            ucwords(...),
        ];

        foreach ($transformations as $transform) {
            if ($transform($comparison) === $comparison) {
                return $transform($value);
            }
        }

        return $value;
    }
}
