<?php

declare(strict_types=1);

namespace Nexus\Php;

use Nexus\Project\Project;
use PhpParser\Comment\Doc;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Enum_;
use PhpParser\Node\Stmt\Interface_;
use PhpParser\Node\Stmt\Trait_;

/**
 * Reads the declaration of a project class, trait, interface or enum from its file.
 */
final readonly class ClassSource
{
    /**
     * @param PhpFileParser $parser parses the file of a class
     * @param ParsedFiles $files keeps the trees of the files read most lately, which a run
     *                            shares among its readers; {@see ProjectCode} keeps the facts
     *                            it reads instead
     */
    public function __construct(
        private PhpFileParser $parser,
        private ParsedFiles $files = new ParsedFiles(),
    ) {}

    /**
     * The syntax tree of a method the class or trait declares in its own body, named without
     * regard to case as PHP does, with every name resolved.
     *
     * @return ClassMethod|null null when the declaration has no such method, or when its file
     *                          no longer parses or declares it
     */
    public function method(Project $project, ClassInfo $class, string $method): ?ClassMethod
    {
        return $this->declaration($project, $class)?->getMethod($method);
    }

    /**
     * The doc comment right above the declaration of the class or trait.
     *
     * @return Doc|null null when it has none, or when its file no longer parses or declares it
     */
    public function docComment(Project $project, ClassInfo $class): ?Doc
    {
        return $this->declaration($project, $class)?->getDocComment();
    }

    /**
     * The namespace and imports in effect where the class or trait is declared, for the class
     * names its doc comment writes.
     *
     * @return NameScope|null null when its file no longer parses or declares it
     */
    public function nameScope(Project $project, ClassInfo $class): ?NameScope
    {
        $parsed = $this->parsed($project, $class);
        $declaration = $parsed === null ? null : $this->find($parsed, $class);

        return $parsed === null || $declaration === null ? null : NameScope::around($parsed->statements, $declaration);
    }

    /**
     * The syntax tree of the declaration of the class, trait, interface or enum, every name
     * resolved.
     *
     * @return ClassLike|null null when its file no longer parses or declares it
     */
    public function declaration(Project $project, ClassInfo $class): ?ClassLike
    {
        $parsed = $this->parsed($project, $class);

        return $parsed === null ? null : $this->find($parsed, $class);
    }

    /**
     * The declaration, as {@see declaration()} gives it, parsed only when the text of its file
     * matches the pattern, which spares parsing a file that cannot hold what a reader looks
     * for, such as a registration.
     *
     * @param string $pattern a regular expression for the text of the file
     *
     * @return ClassLike|null null when the text does not match, or the file no longer parses
     *                        or declares it
     */
    public function declarationMentioning(Project $project, ClassInfo $class, string $pattern): ?ClassLike
    {
        return preg_match($pattern, $project->read($class->location->file) ?? '') === 1 ? $this->declaration($project, $class) : null;
    }

    /**
     * @return ParsedCode|null the code of the file of the class, null when it can no longer be
     *                         read or parsed
     */
    private function parsed(Project $project, ClassInfo $class): ?ParsedCode
    {
        $path = $project->path($class->location->file);
        $code = is_readable($path) ? file_get_contents($path) : false;

        try {
            return $code === false ? null : $this->files->parsed($code, $this->parser->parsed(...));
        } catch (UnparsableFile) {
            return null;
        }
    }

    /**
     * The declaration of the kind and the name of the class among those the code holds.
     */
    private function find(ParsedCode $parsed, ClassInfo $class): ?ClassLike
    {
        $kind = match (true) {
            $class->isTrait => Trait_::class,
            $class->isInterface => Interface_::class,
            $class->isEnum => Enum_::class,
            default => Class_::class,
        };

        return array_find(
            $parsed->declarations,
            static fn(ClassLike $node): bool => $node instanceof $kind && strcasecmp((string) $node->namespacedName, $class->name) === 0,
        );
    }
}
