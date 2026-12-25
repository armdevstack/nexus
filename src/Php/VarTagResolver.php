<?php

declare(strict_types=1);

namespace Nexus\Php;

use Override;
use PhpParser\Comment\Doc;
use PhpParser\NameContext;
use PhpParser\Node;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassConst;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Const_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Property;
use PhpParser\NodeVisitorAbstract;
use PHPStan\PhpDocParser\Ast\PhpDoc\VarTagValueNode;
use PHPStan\PhpDocParser\Ast\Type\GenericTypeNode;
use PHPStan\PhpDocParser\Ast\Type\IdentifierTypeNode;
use PHPStan\PhpDocParser\Ast\Type\IntersectionTypeNode;
use PHPStan\PhpDocParser\Ast\Type\NullableTypeNode;
use PHPStan\PhpDocParser\Ast\Type\TypeNode;
use PHPStan\PhpDocParser\Ast\Type\UnionTypeNode;

/**
 * Reads the inline `@var` tags of the statements of PHP code as PHPStan applies them, and keeps
 * each as a {@see VarTag} on the node it speaks of: a tag that names the variable a statement
 * assigns, or that names none, on that assignment; a tag that names another variable, as the
 * one above a `foreach` names the variable of the loop, on the statement. Each doc comment
 * above a statement counts, a later one replacing what an earlier one tags a variable with.
 * The class names of a tag resolve as the names of the code around it, so it walks after the
 * name resolver, in the same walk.
 */
final class VarTagResolver extends NodeVisitorAbstract
{
    /**
     * PhpDocNodeResolver::resolveVarTags() reads these in order, a later one replacing an
     * earlier one for its variable; the tags without a variable of the last that has any
     * stand for the whole comment.
     */
    private const array TAGS = ['@var', '@phan-var', '@psalm-var', '@phpstan-var'];

    /**
     * A doc comment that holds none of the tags is not parsed.
     */
    private const string MENTION = '/@(?:phan-|psalm-|phpstan-)?var\b/';

    /**
     * The names TypeNodeResolver reads as types of PHPDoc's own rather than as classes, those
     * without a hyphen: a name with one is never a class.
     */
    private const array KEYWORDS = [
        'array', 'bool', 'boolean', 'callable', 'double', 'empty', 'false', 'float', 'int', 'integer', 'iterable', 'list', 'mixed', 'never',
        'noreturn', 'null', 'number', 'numeric', 'object', 'parent', 'resource', 'scalar', 'self', 'static', 'string', 'true', 'void',
    ];

    /**
     * The statements whose doc comment describes what they declare, those PHPStan applies no
     * `@var` tag of to a variable.
     */
    private const array DECLARATIONS = [Property::class, ClassConst::class, Const_::class, ClassLike::class, Function_::class, ClassMethod::class];

    /**
     * @param NameContext $names the namespace and the imports of the code being walked, as the
     *                           name resolver keeps them
     * @param DocCommentParser $parser reads the tags the way PHPStan does
     */
    public function __construct(
        private readonly NameContext $names,
        private readonly DocCommentParser $parser,
    ) {}

    /**
     * Keeps the tags of a statement on the nodes they speak of. A tag whose type names no
     * class, such as `int $count`, is kept on none.
     */
    #[Override]
    public function enterNode(Node $node): null
    {
        if (! $node instanceof Stmt || $node->getComments() === [] || $this->declares($node)) {
            return null;
        }

        $tags = $this->tags($node);

        if ($tags === []) {
            return null;
        }

        [$assign, $variable] = self::assignment($node) ?? [null, ''];
        $assigned = $assign === null ? [] : ($tags[$variable] ?? $tags[''] ?? []);

        if ($assign !== null && $assigned !== []) {
            $assign->setAttribute(VarTag::ATTRIBUTE, [new VarTag($variable, $assigned)]);
        }

        $others = array_filter(array_diff_key($tags, ['' => true, $variable => true]));

        if ($others !== []) {
            $node->setAttribute(VarTag::ATTRIBUTE, array_map(static fn(string $name, array $classes): VarTag => new VarTag($name, $classes), array_keys($others), $others));
        }

        return null;
    }

    /**
     * Whether the statement declares a class, a function, a method, a property or a constant,
     * which its doc comment describes.
     */
    private function declares(Stmt $statement): bool
    {
        return array_any(self::DECLARATIONS, static fn(string $declaration): bool => $statement instanceof $declaration);
    }

    /**
     * @return array<string, list<string>> variable => the classes its tag names, `''` for the
     *                                     tag without a variable; each doc comment replaces
     *                                     what the ones before it tag a variable with
     */
    private function tags(Stmt $statement): array
    {
        $tags = [];

        foreach ($statement->getComments() as $comment) {
            if ($comment instanceof Doc && preg_match(self::MENTION, $comment->getText()) === 1) {
                $tags = array_replace($tags, $this->commentTags($comment));
            }
        }

        return $tags;
    }

    /**
     * The tags of one doc comment, as PHPStan resolves them: a comment that holds a tag without
     * a variable stands for that tag alone, and one too long or too deep to parse safely holds
     * none, which leaves the variables to what the code shows.
     *
     * @return array<string, list<string>> as {@see tags()} gives them
     */
    private function commentTags(Doc $comment): array
    {
        try {
            $doc = $this->parser->parse($comment)->node;
        } catch (UnreadableDocComment) {
            return [];
        }

        $named = [];
        $unnamed = null;

        foreach (self::TAGS as $name) {
            $values = $doc->getVarTagValues($name);
            $unnamed = array_find($values, static fn(VarTagValueNode $tag): bool => $tag->variableName === '') ?? $unnamed;

            foreach (array_filter($values, static fn(VarTagValueNode $tag): bool => $tag->variableName !== '') as $tag) {
                $named[substr($tag->variableName, 1)] = $this->classes($tag->type);
            }
        }

        return $unnamed === null ? $named : ['' => $this->classes($unnamed->type)];
    }

    /**
     * @return list<string> the classes the type names, fully qualified: those of a union, an
     *                      intersection or a nullable type, and the class of a generic type,
     *                      as `Collection<int, Post>` is a collection
     */
    private function classes(TypeNode $type): array
    {
        return match (true) {
            $type instanceof IdentifierTypeNode => $this->className($type->name),
            $type instanceof NullableTypeNode, $type instanceof GenericTypeNode => $this->classes($type->type),
            $type instanceof UnionTypeNode, $type instanceof IntersectionTypeNode => array_values(array_unique(array_merge(...array_map($this->classes(...), $type->types)))),
            default => [],
        };
    }

    /**
     * @return list<string> the class the name stands for where the tag is, as PHP resolves a
     *                      name the code writes there; nothing for a type of PHPDoc's own,
     *                      such as `null` or `non-empty-string`
     */
    private function className(string $name): array
    {
        if (str_contains($name, '-') || in_array(strtolower($name), self::KEYWORDS, true)) {
            return [];
        }

        $written = str_starts_with($name, '\\') ? new FullyQualified(substr($name, 1)) : new Name($name);

        return [$this->names->getResolvedClassName($written)->toString()];
    }

    /**
     * @return array{Assign, string}|null the assignment the statement makes of a variable, as
     *                                    in `$post = ...`, with the variable; null for any
     *                                    other statement
     */
    private static function assignment(Stmt $statement): ?array
    {
        $assign = $statement instanceof Expression ? $statement->expr : null;

        return $assign instanceof Assign && $assign->var instanceof Variable && is_string($assign->var->name) ? [$assign, $assign->var->name] : null;
    }
}
