<?php

declare(strict_types=1);

namespace Nexus\Php;

use Nexus\Diagnostics\Doubt;
use Nexus\Graph\SourceLocation;
use Nexus\Project\Project;
use PHPStan\PhpDocParser\Ast\PhpDoc\PhpDocNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\PhpDocTagNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\PropertyTagValueNode;

/**
 * Reads the properties a class declares in doc comments as PHPStan resolves them: the tags of
 * the class itself, then of each trait it uses, depth first, then the same for its parent.
 * Interfaces and classes outside the project are not read.
 */
final readonly class DocProperties
{
    /**
     * PhpDocNodeResolver::resolvePropertyTags() reads these in order, a later one replacing
     * the type of an earlier one.
     */
    private const array READ_TAGS = ['@property', '@phpstan-property', '@property-read', '@phpstan-property-read'];

    /**
     * These declare a property that cannot be read, unless a read tag declares it too.
     */
    private const array WRITE_TAGS = ['@property-write', '@phpstan-property-write'];

    /**
     * @param ClassSource $source reads the doc comment of a class or trait
     * @param DocCommentParser $parser reads its tags
     * @param DocNullability $nullability tells whether the type of a tag includes null
     */
    public function __construct(
        private ClassSource $source,
        private DocCommentParser $parser,
        private DocNullability $nullability,
    ) {}

    /**
     * The properties of the class, each as PHPStan finds it first. A doc comment too long or
     * too deep to parse safely is skipped, and the first one becomes the doubt.
     */
    public function of(Project $project, ClassIndex $classes, string $class): ClassDocProperties
    {
        $properties = [];
        $unread = null;

        foreach ($classes->lineage($class) as $info) {
            foreach ($this->withTraits($classes, $info) as $part) {
                $declared = $this->declared($project, $part);
                $properties += $declared->properties;
                $unread ??= $declared->doubt === null ? null : $declared;
            }
        }

        return new ClassDocProperties($properties, $unread?->doubt);
    }

    /**
     * @param array<string, true> $seen the lowercase names already walked, so a trait that
     *                                  uses itself, which PHP refuses, cannot loop
     *
     * @return list<ClassInfo> the class, then each trait of the project it uses, depth first
     */
    private function withTraits(ClassIndex $classes, ClassInfo $class, array &$seen = []): array
    {
        $seen[strtolower($class->name)] = true;
        $parts = [$class];

        foreach ($class->traits as $name) {
            $trait = $classes->trait($name);

            if ($trait !== null && ! isset($seen[strtolower($trait->name)])) {
                array_push($parts, ...$this->withTraits($classes, $trait, $seen));
            }
        }

        return $parts;
    }

    /**
     * The properties the doc comment of the class or trait itself declares, or why it cannot
     * be read.
     */
    private function declared(Project $project, ClassInfo $part): ClassDocProperties
    {
        $comment = $this->source->docComment($project, $part);

        if ($comment === null) {
            return new ClassDocProperties();
        }

        try {
            $doc = $this->parser->parse($comment);
        } catch (UnreadableDocComment $exception) {
            return new ClassDocProperties(
                doubt: new Doubt("Cannot read the doc comment of {$part->name}: {$exception->getMessage()}", new SourceLocation($part->location->file, $comment->getStartLine())),
            );
        }

        $properties = [];
        $opaque = $this->nullability->opaqueNames($doc->node);

        foreach ($this->tags($doc->node, self::READ_TAGS) as [$tag, $value]) {
            $name = substr($value->propertyName, 1);
            $properties[$name] = new DocProperty($name, $part->name, $tag->name, $doc->text($value->type), $this->nullability->allowsNull($value->type, $opaque), $this->location($part, $comment->getStartLine(), $doc, $tag));
        }

        foreach ($this->tags($doc->node, self::WRITE_TAGS) as [$tag, $value]) {
            $name = substr($value->propertyName, 1);
            $properties[$name] ??= new DocProperty($name, $part->name, $tag->name, null, false, $this->location($part, $comment->getStartLine(), $doc, $tag));
        }

        return new ClassDocProperties($properties);
    }

    /**
     * @param list<string> $names
     *
     * @return list<array{PhpDocTagNode, PropertyTagValueNode}> the readable tags with those
     *                                                          names, in the order of the
     *                                                          names, then of the comment
     */
    private function tags(PhpDocNode $doc, array $names): array
    {
        $tags = [];

        foreach (array_merge(...array_map($doc->getTagsByName(...), $names)) as $tag) {
            if ($tag->value instanceof PropertyTagValueNode) {
                $tags[] = [$tag, $tag->value];
            }
        }

        return $tags;
    }

    /**
     * @param int $commentLine the line the doc comment starts on, where the tag lines count from
     */
    private function location(ClassInfo $part, int $commentLine, ParsedDocComment $doc, PhpDocTagNode $tag): SourceLocation
    {
        return new SourceLocation($part->location->file, $commentLine + ($doc->line($tag) ?? 1) - 1);
    }
}
