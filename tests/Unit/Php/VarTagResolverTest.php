<?php

declare(strict_types=1);

use Nexus\Php\PhpFileParser;
use Nexus\Php\VarTag;
use PhpParser\Node;
use PhpParser\NodeFinder;

/**
 * The inline `@var` tags the parser keeps on the nodes of the code, each as the kind of the
 * node, its line, the variable and the classes the tag names.
 *
 * @return list<string>
 */
function keptVarTags(string $code): array
{
    $kept = [];

    foreach (new NodeFinder()->find(new PhpFileParser()->parseCode($code), static fn(Node $node): bool => VarTag::of($node) !== []) as $node) {
        foreach (VarTag::of($node) as $tag) {
            $kept[] = "{$node->getType()} at line {$node->getStartLine()}: \${$tag->variable} " . implode('|', $tag->classes);
        }
    }

    return $kept;
}

/**
 * A method of a class in `App\Services` that imports a model and a collection, with the
 * statements given as its body.
 */
function methodWithBody(string $body): string
{
    $indented = implode("\n", array_map(static fn(string $line): string => $line === '' ? '' : "        {$line}", explode("\n", $body)));

    return "<?php\n\nnamespace App\\Services;\n\nuse App\\Models\\Post;\nuse Illuminate\\Support\\Collection;\n\nfinal class Publisher\n{\n    public function run(array \$posts, \$author): void\n    {\n{$indented}\n    }\n}\n";
}

it('keeps a tag on the assignment it stands above, and one of another variable on its statement', function (): void {
    expect(keptVarTags(methodWithBody(<<<'PHP'
        /** @var Post $post */
        $post = $this->find();
        /** @var Draft */
        $draft = $this->repository;
        /** @var Author $author */
        $author->notify();
        /** @var Post $item */
        foreach ($posts as $item) {}
        /** @var Post $first */
        $second = $first = $this->first();
        /**
         * @var Post $latest
         * @var Author $editor
         */
        $latest = $this->latest();
        PHP)))->toBe([
        'Expr_Assign at line 13: $post App\Models\Post',
        'Expr_Assign at line 15: $draft App\Services\Draft',
        'Stmt_Expression at line 17: $author App\Services\Author',
        'Stmt_Foreach at line 19: $item App\Models\Post',
        'Stmt_Expression at line 21: $first App\Models\Post',
        'Stmt_Expression at line 26: $editor App\Services\Author',
        'Expr_Assign at line 26: $latest App\Models\Post',
    ]);
});

it('reads the tags as PHPStan does: a later comment or kind of tag replaces an earlier one, and a tag without a variable stands for its comment', function (): void {
    expect(keptVarTags(methodWithBody(<<<'PHP'
        /** @var Post $post */
        /** @var Author $post */
        $post = $this->find();
        /**
         * @phpstan-var Author $editor
         * @var Post $editor
         */
        $editor = $this->find();
        /**
         * @var Post
         * @var Author $other
         */
        $draft = $this->find();
        /** @var Post $author */
        $author->publish();
        PHP)))->toBe([
        'Expr_Assign at line 14: $post App\Services\Author',
        'Expr_Assign at line 19: $editor App\Services\Author',
        'Expr_Assign at line 24: $draft App\Models\Post',
        'Stmt_Expression at line 26: $author App\Models\Post',
    ]);
});

it('reads the classes a type names, as PHP resolves the names of the code around the tag', function (string $type, array $classes): void {
    $kept = keptVarTags(methodWithBody("/** @var {$type} \$post */\n\$post = \$this->find();"));

    expect($kept)->toBe($classes === [] ? [] : ['Expr_Assign at line 13: $post ' . implode('|', $classes)]);
})->with([
    'an imported class' => ['Post', ['App\Models\Post']],
    'a class of the namespace' => ['Draft', ['App\Services\Draft']],
    'a fully qualified class' => ['\App\Models\Post', ['App\Models\Post']],
    'a class or null' => ['Post|null', ['App\Models\Post']],
    'a nullable class' => ['?Post', ['App\Models\Post']],
    'an intersection' => ['Post&Publishable', ['App\Models\Post', 'App\Services\Publishable']],
    'a generic class, as its class' => ['Collection<int, Post>', ['Illuminate\Support\Collection']],
    'a builtin type' => ['int', []],
    'an array of objects' => ['Post[]', []],
    'a list of objects' => ['list<Post>', []],
    'a type of PHPDoc with a hyphen' => ['non-empty-string', []],
    'the name of a class' => ['class-string<Post>', []],
    'the class itself' => ['static', []],
]);

it('keeps no tag of a declaration, of a plain comment, or of a doc comment too long to parse safely', function (): void {
    $long = '/** @var Post $post ' . str_repeat('x', 70_000) . ' */';

    expect(keptVarTags(<<<PHP
        <?php

        namespace App\\Services;

        use App\\Models\\Post;

        final class Publisher
        {
            /** @var Post */
            private \$post;

            /** @var Post */
            public const DRAFT = null;

            /**
             * @var Post \$post
             */
            public function run(): void
            {
                /* @var Post \$post */
                \$post = \$this->find();
                // @var Post \$post
                \$post = \$this->find();
                {$long}
                \$post = \$this->find();
            }
        }
        PHP))->toBe([]);
});
