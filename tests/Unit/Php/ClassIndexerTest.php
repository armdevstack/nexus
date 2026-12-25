<?php

declare(strict_types=1);

use Nexus\Diagnostics\Diagnostics;
use Nexus\Php\ClassInfo;
use Nexus\Php\SelfCall;
use Nexus\Php\Visibility;

it('indexes project classes with their parents, methods and literal properties', function (): void {
    $classes = collectInto('blog')->classes;
    $category = $classes->find('App\Models\Category');

    expect($classes->count())->toBe(24)
        ->and($category?->parent)->toBe('Illuminate\Database\Eloquent\Model')
        ->and($category?->property('table')?->defaultString)->toBe('post_categories')
        ->and((string) $classes->find('app\http\controllers\postcontroller')?->methodLocation('show'))
        ->toBe('app/Http/Controllers/PostController.php:31');
});

it('reads a default the source spells out as a string: a literal, a class name, a constant of the class, or joined, but not self::class', function (): void {
    $root = temporaryProject(['app/Http/Resources/PostCollection.php' => <<<'PHP'
        <?php

        namespace App\Http\Resources;

        use Illuminate\Http\Resources\Json\ResourceCollection;

        class PostCollection extends ResourceCollection
        {
            private const string PREFIX = 'blog_';

            public $collects = PostResource::class;

            protected $table = self::PREFIX . 'posts';

            protected $model = self::class;

            protected $wrap = 'data';

            protected $columns = ['id'];

            protected $owner = null;
        }
        PHP]);

    try {
        $class = services()->classIndexer()->index(services()->projectLoader()->load($root), new Diagnostics()->scope('classes'))->find('App\Http\Resources\PostCollection');
        $defaults = array_map(static fn(string $property): array => [$class?->property($property)?->defaultString, $class?->property($property)?->hasDefault], ['collects', 'table', 'model', 'wrap', 'columns', 'owner']);

        expect($defaults)->toBe([
            ['App\Http\Resources\PostResource', true],
            ['blog_posts', true],
            [null, true],
            ['data', true],
            [null, true],
            [null, false],
        ]);
    } finally {
        removeDirectory($root);
    }
});

it('knows the lines of each class and method, to place a changed line', function (): void {
    $classes = collectInto('blog')->classes;
    $controller = $classes->find('App\Http\Controllers\PostController');

    expect([$controller?->lines->start, $controller?->lines->end])->toBe([11, 44])
        ->and($controller?->methodAt(35))->toBe('show')
        ->and($controller?->methodAt(13))->toBe('__construct')
        ->and($controller?->methodAt(16))->toBeNull()
        ->and(array_map(static fn(ClassInfo $class): string => $class->name, $classes->inFile('app/Http/Controllers/PostController.php')))
        ->toBe(['App\Http\Controllers\PostController']);
});

it('counts the comments above a class or method as its lines, and locates it below them', function (): void {
    $root = temporaryProject(['app/Report.php' => <<<'PHP'
        <?php

        namespace App;

        /**
         * Totals for the dashboard.
         */
        final class Report
        {
            private int $total = 0;

            /**
             * @return int the total so far
             */
            public function total(): int
            {
                return $this->total;
            }
        }
        PHP]);

    try {
        $report = services()->classIndexer()->index(services()->projectLoader()->load($root), new Diagnostics()->scope('classes'))->find('App\Report');

        expect([$report?->lines->start, $report?->lines->declaredAt, $report?->lines->end])->toBe([5, 8, 19])
            ->and((string) $report?->location)->toBe('app/Report.php:8')
            ->and($report?->methodAt(12))->toBe('total')
            ->and($report?->methodAt(11))->toBeNull()
            ->and((string) $report?->methodLocation('total'))->toBe('app/Report.php:15');
    } finally {
        removeDirectory($root);
    }
});

it('finds the concrete project classes that implement an interface', function (): void {
    $classes = collectInto('blog')->classes;
    $names = static fn(string $interface): array => array_map(
        static fn(ClassInfo $class): string => $class->name,
        $classes->implementations($interface),
    );

    expect($names('App\Contracts\TagRepository'))->toBe(['App\Repositories\EloquentTagRepository'])
        ->and($classes->find('App\Repositories\EloquentTagRepository')?->interfaces)->toBe(['App\Contracts\TagRepository'])
        ->and($names('App\Contracts\Missing'))->toBe([]);
});

it('walks the ancestors of a class until it leaves the project', function (): void {
    expect(collectInto('blog')->classes->ancestors('App\Models\Comment'))
        ->toBe(['App\Models\BaseModel', 'Illuminate\Database\Eloquent\Model']);
});

it('reports a file it cannot parse and keeps indexing', function (): void {
    $context = collectInto('broken');

    expect($context->classes->count())->toBe(0)
        ->and(describeDiagnostics($context->diagnostics->all()))
        ->toBe([
            "classes app/Broken.php:8: PHP syntax error: Syntax error, unexpected '}', expecting T_VARIABLE",
            'classes app/DuplicateImport.php:6: PHP compile error: Cannot use Baz\\Bar as Bar because the name is already in use',
        ]);
});

it('reads only files inside the project, whatever autoload paths and links point to', function (): void {
    $outside = temporaryDirectory();
    file_put_contents("{$outside}/Secret.php", "<?php\n\nnamespace Shared;\n\nclass Secret {}\n");
    $root = temporaryProject([
        'composer.json' => json_encode(['require' => ['laravel/framework' => '^12.0'], 'autoload' => ['psr-4' => [
            'App\\' => 'app/',
            'Shared\\' => '../' . basename($outside) . '/',
        ]]], JSON_THROW_ON_ERROR),
        'app/Order.php' => "<?php\n\nnamespace App;\n\nclass Order {}\n",
    ]);
    symlink("{$outside}/Secret.php", "{$root}/app/Secret.php");

    try {
        $diagnostics = new Diagnostics();
        $classes = services()->classIndexer()->index(services()->projectLoader()->load($root), $diagnostics->scope('classes'));

        expect(array_map(static fn(ClassInfo $class): string => $class->name, $classes->all()))->toBe(['App\Order'])
            ->and(describeDiagnostics($diagnostics->all()))->toBe([
                'classes: Autoload directory ../' . basename($outside) . ' in composer.json is outside the project and is not read.',
                'classes: app/Secret.php links to a file outside the project and is not read.',
            ]);
    } finally {
        removeDirectory($root);
        removeDirectory($outside);
    }
});

/**
 * @param array<string, string> $files
 * @param array<string, mixed> $autoload
 *
 * @return array{list<string>, list<string>} each class at its file, and the diagnostics
 */
function indexClasses(array $files, array $autoload = ['App\\' => 'app/'], ?Closure $prepare = null): array
{
    $root = temporaryProject([
        'composer.json' => json_encode(['require' => ['laravel/framework' => '^12.0'], 'autoload' => ['psr-4' => $autoload]], JSON_THROW_ON_ERROR),
        ...$files,
    ]);

    try {
        $prepare?->__invoke($root);
        $diagnostics = new Diagnostics();
        $classes = services()->classIndexer()->index(services()->projectLoader()->load($root), $diagnostics->scope('classes'));

        return [
            array_map(static fn(ClassInfo $class): string => "{$class->name} at {$class->location}", $classes->all()),
            describeDiagnostics($diagnostics->all()),
        ];
    } finally {
        foreach (glob("{$root}/app/*", GLOB_ONLYDIR) ?: [] as $directory) {
            chmod($directory, 0o755);
        }

        removeDirectory($root);
    }
}

it('places classes at the paths git uses, however composer.json writes the autoload directory', function (string $directory): void {
    expect(indexClasses(['app/Order.php' => "<?php\n\nnamespace App;\n\nclass Order {}\n"], ['App\\' => $directory]))
        ->toBe([['App\Order at app/Order.php:5'], []]);
})->with(['./app/', 'app//', 'app/../app', 'app']);

it('places a class at its real path when an autoload directory is a link inside the project', function (): void {
    [$classes] = indexClasses(
        ['src/app/Order.php' => "<?php\n\nnamespace App;\n\nclass Order {}\n"],
        prepare: static fn(string $root): bool => symlink("{$root}/src/app", "{$root}/app"),
    );

    expect($classes)->toBe(['App\Order at src/app/Order.php:5']);
});

it('reports a directory it cannot read and keeps indexing', function (): void {
    expect(indexClasses(
        ['app/Order.php' => "<?php\n\nnamespace App;\n\nclass Order {}\n", 'app/Locked/Secret.php' => "<?php\n\nnamespace App\\Locked;\n\nclass Secret {}\n"],
        prepare: static fn(string $root): bool => chmod("{$root}/app/Locked", 0o000),
    ))->toBe([
        ['App\Order at app/Order.php:5'],
        ['classes: app/Locked cannot be read; the PHP files in it are not read.'],
    ]);
});

it('reports a linked directory it does not follow', function (): void {
    expect(indexClasses(
        ['app/Order.php' => "<?php\n\nnamespace App;\n\nclass Order {}\n", 'lib/Billing/Invoice.php' => "<?php\n\nnamespace App\\Billing;\n\nclass Invoice {}\n"],
        prepare: static fn(string $root): bool => symlink("{$root}/lib/Billing", "{$root}/app/Billing"),
    ))->toBe([
        ['App\Order at app/Order.php:5'],
        ['classes: app/Billing links to a directory, which Nexus does not follow; the PHP files in it are not read.'],
    ]);
});

it('keeps the declaration composer autoloads when two files declare a class, and reports the other', function (): void {
    expect(indexClasses([
        'app/Http/Controllers/PostController.php' => "<?php\n\nnamespace App\\Http\\Controllers;\n\nclass PostController {}\n",
        'app/Http/Controllers/Old/PostController_old.php' => "<?php\n\nnamespace App\\Http\\Controllers;\n\nclass PostController {}\n",
    ]))->toBe([
        ['App\Http\Controllers\PostController at app/Http/Controllers/PostController.php:5'],
        ['classes app/Http/Controllers/Old/PostController_old.php:5: App\Http\Controllers\PostController is declared again here; Nexus reads app/Http/Controllers/PostController.php, which composer autoloads.'],
    ]);
});

it('indexes interfaces and enums apart from classes, with their lines, methods and the values of their cases', function (): void {
    $root = temporaryProject([
        'app/Contracts/Priced.php' => "<?php\n\nnamespace App\\Contracts;\n\ninterface Priced extends \\Countable, Taxed\n{\n    public const string CURRENCY = 'EUR';\n\n    public function price(): int;\n}\n",
        'app/Status.php' => "<?php\n\nnamespace App;\n\nenum Status: string implements Contracts\\Priced\n{\n    use Concerns\\Labels;\n\n    case Draft = 'draft';\n\n    public function price(): int\n    {\n        return 0;\n    }\n}\n",
        'app/Rank.php' => "<?php\n\nnamespace App;\n\nenum Rank: INT\n{\n    case First = 1;\n}\n",
        'app/Side.php' => "<?php\n\nnamespace App;\n\nenum Side\n{\n    case Left;\n}\n",
    ]);

    try {
        $classes = services()->classIndexer()->index(services()->projectLoader()->load($root), new Diagnostics()->scope('classes'));
        $priced = $classes->declaration('app\contracts\PRICED');
        $status = $classes->declaration('App\Status');

        expect($classes->all())->toBe([])
            ->and($classes->find('App\Status'))->toBeNull()
            ->and([$priced?->isInterface, $priced?->isEnum, $priced?->isTrait])->toBe([true, false, false])
            ->and($priced?->interfaces)->toBe(['Countable', 'App\Contracts\Taxed'])
            ->and([$priced?->lines->start, $priced?->lines->end, (string) $priced?->location])->toBe([5, 10, 'app/Contracts/Priced.php:5'])
            ->and($priced?->methodAt(9))->toBe('price')
            ->and($priced?->implementsMethod('price'))->toBeFalse()
            ->and([$status?->isEnum, $status?->isInterface])->toBe([true, false])
            ->and($status?->interfaces)->toBe(['App\Contracts\Priced'])
            ->and($status?->traits)->toBe(['App\Concerns\Labels'])
            ->and($status?->implementsMethod('price'))->toBeTrue()
            ->and(array_map($classes->enumBacking(...), ['App\Status', 'app\rank', 'App\Side', 'App\Contracts\Priced']))->toBe(['string', 'int', null, null])
            ->and($classes->declaration('App\Missing'))->toBeNull();
    } finally {
        removeDirectory($root);
    }
});

it('reports an enum or an interface declared again, as it does a class', function (): void {
    expect(indexClasses([
        'app/Status.php' => "<?php\n\nnamespace App;\n\nenum Status {}\n",
        'app/Legacy/Status.php' => "<?php\n\nnamespace App;\n\ninterface Status {}\n",
    ]))->toBe([
        [],
        ['classes app/Legacy/Status.php:5: App\Status is declared again here; Nexus reads app/Status.php, which composer autoloads.'],
    ]);
});

it('indexes traits apart from classes, and composes a class from the traits it uses', function (): void {
    $root = temporaryProject([
        'app/Post.php' => "<?php\n\nnamespace App;\n\nclass Post\n{\n    use Concerns\\Publishes, Concerns\\Missing;\n}\n",
        'app/Concerns/Publishes.php' => "<?php\n\nnamespace App\\Concerns;\n\ntrait Publishes\n{\n    use Dates;\n}\n",
        'app/Concerns/Dates.php' => "<?php\n\nnamespace App\\Concerns;\n\ntrait Dates\n{\n    use Publishes;\n}\n",
    ]);

    try {
        $classes = services()->classIndexer()->index(services()->projectLoader()->load($root), new Diagnostics()->scope('classes'));
        $post = $classes->find('App\Post');

        expect(array_map(static fn(ClassInfo $class): string => $class->name, $classes->all()))->toBe(['App\Post'])
            ->and($classes->find('App\Concerns\Dates'))->toBeNull()
            ->and($classes->trait('app\concerns\dates')?->location->file)->toBe('app/Concerns/Dates.php')
            ->and($post === null ? [] : array_map(static fn(ClassInfo $part): string => $part->name, $classes->composition($post)))
            ->toBe(['App\Post', 'App\Concerns\Publishes', 'App\Concerns\Dates']);
    } finally {
        removeDirectory($root);
    }
});

it('records the call on itself a method made of one return statement starts its value with, and the class it names first', function (): void {
    $classes = appClasses([
        'Models/Post.php' => <<<'PHP'
            class Post extends \Illuminate\Database\Eloquent\Model
            {
                public function comments()
                {
                    return $this->hasMany(Comment::class)->latest()->where('approved', true);
                }

                public function tags()
                {
                    return $this->belongsToMany('\App\Models\Tag');
                }

                public function parent()
                {
                    return $this->belongsTo(related: self::class, foreignKey: 'parent_id');
                }

                public function subject()
                {
                    return $this->morphTo();
                }

                public function drafts()
                {
                    $query = $this->hasMany(Draft::class);

                    return $query;
                }

                public function editor()
                {
                    return Post::query()->first();
                }

                public function owner()
                {
                    return $this->user;
                }
            }
            PHP,
    ]);
    $calls = array_map(static fn(SelfCall $call): array => [$call->method, $call->class], $classes->find('App\Models\Post')->returnedCalls ?? []);

    expect($calls)->toBe([
        'comments' => ['hasMany', 'App\Models\Comment'],
        'tags' => ['belongsToMany', 'App\Models\Tag'],
        'parent' => ['belongsTo', 'self'],
        'subject' => ['morphTo', null],
    ]);
});

it('records the strings the arguments of that call hold, by position or by the name of their parameter', function (): void {
    $classes = appClasses([
        'Models/Post.php' => <<<'PHP'
            class Post extends \Illuminate\Database\Eloquent\Model
            {
                private const string AUTHOR_KEY = 'written_by';

                public function author()
                {
                    return $this->belongsTo(User::class, self::AUTHOR_KEY, 'uuid')->withDefault();
                }

                public function editor()
                {
                    return $this->belongsTo(User::class, null, ownerKey: 'editor_' . 'uuid');
                }

                public function comments()
                {
                    return $this->hasMany(Comment::class, config('blog.comment_key'));
                }

                public function tags()
                {
                    return $this->belongsToMany(Tag::class, ...$this->pivot());
                }
            }
            PHP,
    ]);
    $calls = $classes->find('App\Models\Post')->returnedCalls ?? [];
    $describe = static fn(SelfCall $call): array => [$call->arguments, $call->passes(1, 'foreignKey'), $call->string(2, 'ownerKey')];

    expect(array_map($describe, $calls))->toBe([
        'author' => [[0 => 'App\Models\User', 1 => 'written_by', 2 => 'uuid'], true, 'uuid'],
        'editor' => [[0 => 'App\Models\User', 'ownerKey' => 'editor_uuid'], false, 'editor_uuid'],
        'comments' => [[0 => 'App\Models\Comment', 1 => null], true, null],
        'tags' => [null, true, null],
    ]);
});

it('records the visibility of the methods a class declares private or protected, of the names its trait adaptations give one, and its static methods', function (): void {
    $classes = appClasses([
        'View/Components/Alert.php' => <<<'PHP'
            class Alert extends \Illuminate\View\Component
            {
                use Concerns\Formats {
                    label as protected;
                    title as private heading;
                    summary as excerpt;
                    escape as public;
                }

                public function __construct(public string $type) {}

                public function render() {}

                protected function classes() {}

                private static function icons() {}
            }
            PHP,
    ]);

    $alert = $classes->find('App\View\Components\Alert');

    expect($alert?->visibilities)->toBe(['classes' => Visibility::Protected, 'icons' => Visibility::Private])
        ->and($alert?->staticMethods)->toBe(['icons'])
        ->and($alert?->givenVisibilities)->toBe(['label' => Visibility::Protected, 'heading' => Visibility::Private, 'escape' => Visibility::Public]);
});
