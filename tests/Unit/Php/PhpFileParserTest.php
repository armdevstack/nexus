<?php

declare(strict_types=1);

use Nexus\Php\PhpFileParser;
use Nexus\Php\UnparsableFile;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\NodeFinder;

/**
 * The declarations the parser finds in the code, each as its kind and its namespaced name.
 *
 * @return list<string>
 */
function parsedDeclarations(string $code): array
{
    return array_map(
        static fn(ClassLike $declaration): string => $declaration->getType() . ' ' . $declaration->namespacedName,
        new PhpFileParser()->parsed($code)->declarations,
    );
}

it('finds the named declarations of the code as it resolves the names', function (): void {
    expect(parsedDeclarations(<<<'PHP'
        <?php

        namespace App\Models;

        interface Titled {}

        trait HasTitle {}

        enum Status: string
        {
            case Draft = 'draft';
        }

        final class Post implements Titled
        {
            use HasTitle;
        }
        PHP))->toBe(['Stmt_Interface App\Models\Titled', 'Stmt_Trait App\Models\HasTitle', 'Stmt_Enum App\Models\Status', 'Stmt_Class App\Models\Post']);
});

it('finds a declaration wherever the code holds it, and no anonymous class', function (): void {
    expect(parsedDeclarations(<<<'PHP'
        <?php

        namespace App {
            if (! class_exists(Legacy::class)) {
                class Legacy {}
            }

            function helper(): object
            {
                class Declared {}

                return new class {
                    public function make(): void
                    {
                        $build = function (): void {
                            class Nested {}
                        };
                    }
                };
            }
        }

        namespace {
            class Globally {}
        }
        PHP))->toBe(['Stmt_Class App\Legacy', 'Stmt_Class App\Declared', 'Stmt_Class App\Nested', 'Stmt_Class Globally']);
});

it('finds the declarations a search of the whole tree finds, in the same order', function (string $file): void {
    $parsed = new PhpFileParser()->parsedFile($file);

    expect($parsed->declarations)->toBe(array_values(array_filter(
        new NodeFinder()->findInstanceOf($parsed->statements, ClassLike::class),
        static fn(ClassLike $declaration): bool => $declaration->namespacedName !== null,
    )));
})->with([
    'a model' => [fixturePath('blog') . '/app/Models/Post.php'],
    'a controller' => [fixturePath('blog') . '/app/Http/Controllers/PostController.php'],
    'the parser itself' => [dirname(__DIR__, 3) . '/src/Php/PhpFileParser.php'],
    'a file of php-parser with an anonymous class' => [dirname(__DIR__, 3) . '/vendor/nikic/php-parser/lib/PhpParser/ParserAbstract.php'],
]);

it('gives the statements alone as before, and no code for a file it cannot read', function (): void {
    $parser = new PhpFileParser();

    expect($parser->parseCode("<?php\n\nclass Post {}\n"))->toHaveCount(1)
        ->and(static fn(): mixed => $parser->parsedFile(__DIR__ . '/missing.php'))->toThrow(UnparsableFile::class);
});
