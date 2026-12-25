<?php

declare(strict_types=1);

namespace Nexus\Php;

use Nexus\Graph\SourceLocation;
use Nexus\Project\Project;
use PHPStan\PhpDocParser\Ast\Type\IdentifierTypeNode;

/**
 * Reads the classes the `@mixin` tags of a class name, as PHPStan and IDEs resolve them
 * through the imports of its file.
 */
final readonly class DocMixins
{
    /**
     * @param ClassSource $source reads the doc comment of the class and the imports around it
     * @param DocCommentParser $parser parses the doc comment the way PHPStan does
     */
    public function __construct(
        private ClassSource $source,
        private DocCommentParser $parser,
    ) {}

    /**
     * The classes the class names with `@mixin`, each at the line of its tag. A tag that names
     * more than a class, such as `@mixin Builder<Post>`, names none, and so does a doc comment
     * too long or too deep to parse safely.
     *
     * @return array<string, SourceLocation> class => the tag
     */
    public function of(Project $project, ClassInfo $class): array
    {
        $comment = $this->source->docComment($project, $class);
        $scope = $comment === null ? null : $this->source->nameScope($project, $class);

        try {
            $doc = $comment === null || $scope === null ? null : $this->parser->parse($comment);
        } catch (UnreadableDocComment) {
            return [];
        }

        $mixins = [];

        foreach ($doc?->node->getTagsByName('@mixin') ?? [] as $tag) {
            $type = property_exists($tag->value, 'type') ? $tag->value->type : null;

            if ($type instanceof IdentifierTypeNode && $comment !== null && $scope !== null) {
                $mixins[$scope->resolve($type->name)] ??= new SourceLocation($class->location->file, $comment->getStartLine() + ($doc->line($tag) ?? 1) - 1);
            }
        }

        return $mixins;
    }
}
