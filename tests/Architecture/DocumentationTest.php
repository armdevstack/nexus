<?php

declare(strict_types=1);

use PhpParser\Node\Stmt\ClassLike;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PHPStan\PhpDocParser\Ast\PhpDoc\ParamTagValueNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\PhpDocTagNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\PhpDocTextNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\ReturnTagValueNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\ThrowsTagValueNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\VarTagValueNode;
use PHPStan\PhpDocParser\Lexer\Lexer;
use PHPStan\PhpDocParser\Parser\ConstExprParser;
use PHPStan\PhpDocParser\Parser\PhpDocParser;
use PHPStan\PhpDocParser\Parser\TokenIterator;
use PHPStan\PhpDocParser\Parser\TypeParser;
use PHPStan\PhpDocParser\ParserConfig;
use Symfony\Component\Finder\Finder;

/**
 * Whether a docblock says something in words: a summary, or a description after the type of
 * one of its tags, as in `@return list<string> the tables, parent first`. Types alone do not.
 */
function docblockDescribes(?string $docblock): bool
{
    if ($docblock === null) {
        return false;
    }

    $config = new ParserConfig([]);
    $constants = new ConstExprParser($config);
    $parser = new PhpDocParser($config, new TypeParser($config, $constants), $constants);

    foreach ($parser->parse(new TokenIterator(new Lexer($config)->tokenize($docblock)))->children as $child) {
        $value = $child instanceof PhpDocTagNode ? $child->value : null;
        $text = match (true) {
            $child instanceof PhpDocTextNode => $child->text,
            $value instanceof ParamTagValueNode,
            $value instanceof ReturnTagValueNode,
            $value instanceof VarTagValueNode,
            $value instanceof ThrowsTagValueNode => $value->description,
            default => '',
        };

        if (trim($text) !== '') {
            return true;
        }
    }

    return false;
}

it('documents every class and every public method in words', function (): void {
    $root = dirname(__DIR__, 2);
    $parser = new ParserFactory()->createForNewestSupportedVersion();
    $undocumented = [];

    foreach (Finder::create()->files()->name('*.php')->in(["{$root}/src", "{$root}/benchmark/src"])->sortByName() as $file) {
        $path = substr($file->getPathname(), strlen($root) + 1);

        foreach (new NodeFinder()->findInstanceOf($parser->parse($file->getContents()) ?? [], ClassLike::class) as $class) {
            if ($class->name === null) {
                continue;
            }

            if (! docblockDescribes($class->getDocComment()?->getText())) {
                $undocumented[] = "{$path}: {$class->name}";
            }

            foreach ($class->getMethods() as $method) {
                if ($method->isPublic() && ! docblockDescribes($method->getDocComment()?->getText())) {
                    $undocumented[] = "{$path}: {$class->name}::{$method->name}()";
                }
            }
        }
    }

    expect($undocumented)->toBe([]);
});
