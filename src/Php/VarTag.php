<?php

declare(strict_types=1);

namespace Nexus\Php;

use PhpParser\Node;

/**
 * What an inline `@var` tag states a variable holds: the classes its type names, fully
 * qualified as PHP resolves the names of the code around the tag. {@see VarTagResolver} keeps
 * each on the node it speaks of.
 */
final readonly class VarTag
{
    /**
     * The attribute of a node that holds the tags that speak of it, a list of tags.
     */
    public const string ATTRIBUTE = 'nexusVarTags';

    /**
     * @param string $variable the variable, without `$`
     * @param list<string> $classes the classes the type names, at least one; a builtin type,
     *                              such as `null` in `Post|null`, is left out
     */
    public function __construct(
        public string $variable,
        public array $classes,
    ) {}

    /**
     * @return list<self> the tags kept on the node: on an assignment, the one of the variable
     *                    it writes; on any other statement, those of the variables they name
     */
    public static function of(Node $node): array
    {
        $tags = $node->getAttribute(self::ATTRIBUTE);

        return is_array($tags) ? array_values(array_filter($tags, static fn(mixed $tag): bool => $tag instanceof self)) : [];
    }
}
