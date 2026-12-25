<?php

declare(strict_types=1);

namespace Nexus\Php;

use PHPStan\PhpDocParser\Ast\ConstExpr\ConstFetchNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\PhpDocNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\TemplateTagValueNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\TypeAliasImportTagValueNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\TypeAliasTagValueNode;
use PHPStan\PhpDocParser\Ast\Type\ConditionalTypeForParameterNode;
use PHPStan\PhpDocParser\Ast\Type\ConditionalTypeNode;
use PHPStan\PhpDocParser\Ast\Type\ConstTypeNode;
use PHPStan\PhpDocParser\Ast\Type\GenericTypeNode;
use PHPStan\PhpDocParser\Ast\Type\IdentifierTypeNode;
use PHPStan\PhpDocParser\Ast\Type\NullableTypeNode;
use PHPStan\PhpDocParser\Ast\Type\OffsetAccessTypeNode;
use PHPStan\PhpDocParser\Ast\Type\TypeNode;
use PHPStan\PhpDocParser\Ast\Type\UnionTypeNode;

/**
 * Tells whether a PHPDoc type includes null, as PHPStan reads it, or that the comment alone
 * cannot tell: a type alias, a template, a constant or an offset names a type declared
 * elsewhere, which may or may not include null.
 */
final readonly class DocNullability
{
    /**
     * The types that include null: `mixed`, and `empty`, every value that is falsy.
     */
    private const array NULLABLE = ['null', 'mixed', 'empty'];

    /**
     * @return list<string> the names the comment declares for types it does not spell out, in
     *                      lowercase: its type aliases, those it imports and its templates
     */
    public function opaqueNames(PhpDocNode $comment): array
    {
        $names = [];

        foreach ($comment->getTags() as $tag) {
            $name = match (true) {
                $tag->value instanceof TypeAliasTagValueNode => $tag->value->alias,
                $tag->value instanceof TypeAliasImportTagValueNode => $tag->value->importedAs ?? $tag->value->importedAlias,
                $tag->value instanceof TemplateTagValueNode => $tag->value->name,
                default => null,
            };

            if ($name !== null) {
                $names[] = strtolower($name);
            }
        }

        return $names;
    }

    /**
     * True when the type includes null, false when it does not, null when it names a type
     * the comment alone does not spell out.
     *
     * @param list<string> $opaque the names from {@see opaqueNames()}
     */
    public function allowsNull(TypeNode $type, array $opaque): ?bool
    {
        return match (true) {
            $type instanceof NullableTypeNode => true,
            $type instanceof IdentifierTypeNode => $this->named(strtolower($type->name), $opaque),
            $type instanceof UnionTypeNode => $this->any($type->types, $opaque),
            $type instanceof ConditionalTypeNode, $type instanceof ConditionalTypeForParameterNode => $this->any([$type->if, $type->else], $opaque),
            $type instanceof GenericTypeNode => $this->generic($type, $opaque),
            $type instanceof ConstTypeNode => $type->constExpr instanceof ConstFetchNode ? null : false,
            $type instanceof OffsetAccessTypeNode => null,
            default => false,
        };
    }

    /**
     * @param list<string> $opaque
     */
    private function named(string $name, array $opaque): ?bool
    {
        return match (true) {
            in_array($name, self::NULLABLE, true) => true,
            in_array($name, $opaque, true) => null,
            default => false,
        };
    }

    /**
     * @param array<TypeNode> $types
     * @param list<string> $opaque
     *
     * @return bool|null true when one includes null, else null when one cannot tell, else false
     */
    private function any(array $types, array $opaque): ?bool
    {
        $answers = array_map(fn(TypeNode $type): ?bool => $this->allowsNull($type, $opaque), $types);

        return match (true) {
            in_array(true, $answers, true) => true,
            in_array(null, $answers, true) => null,
            default => false,
        };
    }

    /**
     * A container, such as `Collection<int, Post>`, is never null itself. PHPStan's
     * `__benevolent<string|null>` is the union it wraps; `value-of<...>` is a value of
     * another type, which the comment does not spell out.
     *
     * @param list<string> $opaque
     */
    private function generic(GenericTypeNode $type, array $opaque): ?bool
    {
        return match (strtolower((string) $type->type)) {
            '__benevolent' => $this->any($type->genericTypes, $opaque),
            'value-of' => null,
            default => false,
        };
    }
}
