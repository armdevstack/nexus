<?php

declare(strict_types=1);

use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Builder as SchemaBuilder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Facade;
use Nexus\Analysis\AnalysisContext;
use Nexus\Analysis\AnalysisResult;
use Nexus\Analysis\Collector;
use Nexus\Api\ApiContract;
use Nexus\Api\TypedValue;
use Nexus\Benchmark\RanTest;
use Nexus\Benchmark\TestRun;
use Nexus\Check\CheckResult;
use Nexus\Check\Finding;
use Nexus\Console\Application;
use Nexus\Diagnostics\Diagnostic;
use Nexus\Diagnostics\Diagnostics;
use Nexus\Diagnostics\Doubt;
use Nexus\Discovery\Action\ActionCollector;
use Nexus\Discovery\Migration\MigrationCollector;
use Nexus\Discovery\Model\ModelCollector;
use Nexus\Discovery\Route\RouteCollector;
use Nexus\Graph\Edge;
use Nexus\Graph\EdgeKind;
use Nexus\Graph\Graph;
use Nexus\Graph\Node;
use Nexus\Graph\NodeId;
use Nexus\Graph\NodeKind;
use Nexus\Graph\SourceLocation;
use Nexus\Impact\ProjectFacts;
use Nexus\Laravel\Accessor;
use Nexus\Laravel\AttributeProperty;
use Nexus\Laravel\FieldValue;
use Nexus\Laravel\KeyCast;
use Nexus\Laravel\ListValue;
use Nexus\Laravel\ModelCasts;
use Nexus\Laravel\ModelConnection;
use Nexus\Laravel\ModelSoftDeletes;
use Nexus\Laravel\ModelTimestamps;
use Nexus\Laravel\Mutator;
use Nexus\Laravel\NamedAttributes;
use Nexus\Laravel\ObjectValue;
use Nexus\Laravel\ProjectContainer;
use Nexus\Laravel\ResourceField;
use Nexus\Laravel\ResourceValue;
use Nexus\Laravel\ScalarValue;
use Nexus\Laravel\UnionValue;
use Nexus\Laravel\UnknownValue;
use Nexus\Php\CallGraph;
use Nexus\Php\ClassIndex;
use Nexus\Php\DispatchRuns;
use Nexus\Php\ProjectCode;
use Nexus\Project\Project;
use Nexus\Project\ProjectLoader;
use Nexus\Services;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Process\Process;

/*
 * Collects the cyclic garbage of each test when it ends. PHP collects cycles only when its
 * buffer of possible roots fills, and raises that threshold whenever a collection frees
 * little: after the architecture tests, which keep many objects alive, the threshold is so
 * high that the garbage of each later command run, some 10 MB, piles up to the memory limit.
 * Collecting after every test keeps the suite near half of it, at no measurable cost in time.
 */
pest()->afterEach(function (): void {
    gc_collect_cycles();
})->in('Unit', 'Feature', 'Conformance', 'Architecture');

function fixturePath(string $name): string
{
    return __DIR__ . '/Fixtures/' . $name;
}

function collectInto(string $fixture, Collector ...$collectors): AnalysisContext
{
    return collectIn(fixturePath($fixture), ...$collectors);
}

/**
 * @param string $root the directory of a Laravel project
 */
function collectIn(string $root, Collector ...$collectors): AnalysisContext
{
    $project = new ProjectLoader()->load($root);
    $diagnostics = new Diagnostics();
    $context = analysisContext($project, services()->classIndexer()->index($project, $diagnostics->scope('classes')), $diagnostics);

    foreach ($collectors as $collector) {
        $collector->collect($context);
    }

    return $context;
}

function services(): Services
{
    return new Services(artisanTimeoutSeconds: 30.0);
}

/**
 * What the collectors of an analysis share, before any of them ran: the code of the project
 * read as an analysis reads it, its notes recorded in the diagnostics.
 */
function analysisContext(Project $project, ClassIndex $classes = new ClassIndex(), Diagnostics $diagnostics = new Diagnostics()): AnalysisContext
{
    $code = services()->codeReader()->read($project, $classes, $diagnostics);

    return new AnalysisContext($project, $classes, new Graph(), $diagnostics, $code->calls, $code->events);
}

/**
 * The calls of the project's code, as an analysis reads them, with what its service container
 * builds and the listeners of its events.
 */
function callGraph(Project $project, ClassIndex $classes): CallGraph
{
    return services()->codeReader()->read($project, $classes, new Diagnostics())->calls;
}

/**
 * The classes of a small project indexed, each declared in its own file under app/.
 *
 * @param array<string, string> $classes path under app/ => the code of the class, its namespace
 *                                       taken from the path
 */
function appClasses(array $classes): ClassIndex
{
    $files = [];

    foreach ($classes as $path => $code) {
        $files["app/{$path}"] = classFile('App\\' . str_replace('/', '\\', dirname($path)), $code);
    }

    $root = temporaryProject($files);

    try {
        $project = services()->projectLoader()->load($root);

        return services()->classIndexer()->index($project, new Diagnostics()->scope('classes'));
    } finally {
        removeDirectory($root);
    }
}

/**
 * The code of the project as the call graph reads it, with no service container of its own and
 * the methods Laravel runs for what the code hands it as `$dispatch` tells them.
 */
function projectCode(Project $project, ClassIndex $classes, DispatchRuns $dispatch): ProjectCode
{
    return new ProjectCode(services()->classSource(), services()->frameworkCalls(), $project, $classes, new ProjectContainer(), $dispatch);
}

/**
 * An analysis of the project that built the graph, as a report or an impact run takes it.
 *
 * @param list<Diagnostic> $diagnostics
 */
function analysisResult(Project $project, Graph $graph, array $diagnostics = [], float $seconds = 0.0, ClassIndex $classes = new ClassIndex()): AnalysisResult
{
    return new AnalysisResult($project, $graph, $diagnostics, $seconds, $classes, callGraph($project, $classes));
}

/**
 * The calls, the casts, the config reads, the views, the components and the calls of the views
 * of the project, as an impact run reads them.
 */
function projectFacts(Graph $graph, ClassIndex $classes, Project $project): ProjectFacts
{
    $calls = callGraph($project, $classes);

    return new ProjectFacts(
        $calls,
        services()->castedModelsReader()->read($graph, $classes, $project, new Diagnostics()->scope('casts')),
        services()->configReadersReader()->read($classes, $project, new Diagnostics()->scope('config')),
        services()->viewsReader()->read($classes, $project, $calls, new Diagnostics()->scope('views')),
        services()->componentsReader()->read($classes, $calls),
        services()->viewCallsReader()->read($project, $classes, $calls, new Diagnostics()->scope('views')),
    );
}

function migrationCollector(): MigrationCollector
{
    return services()->migrationCollector();
}

function modelCollector(): ModelCollector
{
    return services()->modelCollector();
}

function actionCollector(): ActionCollector
{
    return services()->actionCollector();
}

function routeCollector(): RouteCollector
{
    return services()->routeCollector();
}

/**
 * @return array<string, string> column name => type, with a trailing "?" when nullable
 */
function columnsOf(Graph $graph, string $table): array
{
    $columns = [];

    foreach ($graph->edgesFrom(NodeId::table($table), EdgeKind::HasColumn) as $edge) {
        $column = $graph->node($edge->target);
        $name = substr((string) $column?->label, strlen($table) + 1);
        $columns[$name] = $column?->attributes['type'] . ($column?->attributes['nullable'] === true ? '?' : '');
    }

    return $columns;
}

/**
 * @return list<string> "source -> target (confidence)"
 */
function describeEdges(Graph $graph, EdgeKind $kind): array
{
    return array_map(
        static fn(Edge $edge): string => "{$edge->source} -> {$edge->target} ({$edge->confidence->value})",
        $graph->edges($kind),
    );
}

/**
 * @return string a file of the project that declares the code in the namespace
 */
function classFile(string $namespace, string $code): string
{
    return "<?php\n\nnamespace {$namespace};\n\n{$code}\n";
}

/**
 * @param list<string> $keys the attributes to show
 *
 * @return list<string> each node of the kind, with the attributes
 */
function describeNodes(Graph $graph, NodeKind $kind, array $keys): array
{
    return array_map(
        static fn(Node $node): string => trim($node->id . ' ' . implode(' ', array_map(static fn(string $key): string => $key . '=' . implode(',', (array) ($node->attributes[$key] ?? [])), $keys))),
        $graph->nodes($kind),
    );
}

/**
 * @param list<Diagnostic> $diagnostics
 *
 * @return list<string> "source location: message"
 */
function describeDiagnostics(array $diagnostics): array
{
    return array_map(
        static fn(Diagnostic $diagnostic): string => trim("{$diagnostic->source} {$diagnostic->location}") . ": {$diagnostic->message}",
        $diagnostics,
    );
}

/**
 * @return list<string> each test of the run as "key | file | outcome"
 */
function describeTests(TestRun $run): array
{
    return array_map(static fn(RanTest $test): string => "{$test->key()} | {$test->file} | {$test->outcome->value}", $run->tests);
}

function temporaryDirectory(): string
{
    $directory = sys_get_temp_dir() . '/nexus-tests-' . bin2hex(random_bytes(8));
    mkdir($directory, 0o755, true);

    return $directory;
}

/**
 * A minimal Laravel project in a temporary directory: artisan, composer.json and the given files.
 *
 * @param array<string, string> $files path relative to the project => contents
 */
function temporaryProject(array $files = []): string
{
    $root = temporaryDirectory();
    $files += [
        'artisan' => "<?php\n",
        'composer.json' => json_encode(
            ['require' => ['laravel/framework' => '^12.0'], 'autoload' => ['psr-4' => ['App\\' => 'app/']]],
            JSON_THROW_ON_ERROR,
        ),
    ];

    writeFiles($root, $files);

    return $root;
}

/**
 * @param array<string, string> $files path relative to the root => contents
 */
function writeFiles(string $root, array $files): void
{
    foreach ($files as $path => $contents) {
        $file = "{$root}/{$path}";

        if (! is_dir(dirname($file))) {
            mkdir(dirname($file), 0o755, true);
        }

        file_put_contents($file, $contents);
    }
}

/**
 * @return string the text with every run of whitespace as one space, to match terminal output
 */
function flatten(string $text): string
{
    return (string) preg_replace('/\s+/', ' ', $text);
}

/**
 * Replaces text in a file of the project.
 */
function rewrite(string $project, string $file, string $from, string $to): void
{
    $path = "{$project}/{$file}";
    file_put_contents($path, str_replace($from, $to, (string) file_get_contents($path)));
}

function copyDirectory(string $from, string $to): void
{
    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);

    foreach ($items as $item) {
        $target = $to . substr($item->getPathname(), strlen($from));
        $item->isDir() ? mkdir($target) : copy($item->getPathname(), $target);
    }
}

function runGit(string $directory, string ...$arguments): void
{
    gitOutput($directory, ...$arguments);
}

function gitOutput(string $directory, string ...$arguments): string
{
    return new Process(['git', '-c', 'user.name=Nexus', '-c', 'user.email=nexus@example.invalid', ...$arguments], $directory)->mustRun()->getOutput();
}

function removeDirectory(string $directory): void
{
    if (! is_dir($directory)) {
        return;
    }

    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );

    foreach ($items as $item) {
        $item->isDir() && ! $item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }

    rmdir($directory);
}

/**
 * Writes an executable shell script that stands in for an outside program, such as the PHP
 * binary of a project.
 *
 * @return string the path of the script
 */
function shellScript(string $path, string $body): string
{
    file_put_contents($path, "#!/bin/sh\n{$body}\n");
    chmod($path, 0o755);

    return $path;
}

/**
 * A test runner for vendor/bin: it prints the coverage mode Xdebug would run in and a summary,
 * copies the report given into the directory of its --coverage-xml option, and exits with the
 * code given.
 *
 * @param string|null $report the coverage report to copy; null writes none
 */
function fakeRunner(int $exitCode = 0, ?string $report = null): string
{
    $report = var_export($report, true);

    return <<<PHP
        <?php

        \$report = {$report};

        foreach (\$argv as \$argument) {
            if (\$report !== null && str_starts_with(\$argument, '--coverage-xml=')) {
                \$target = substr(\$argument, 15);
                mkdir(\$target, 0o755, true);
                \$entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(\$report, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);

                foreach (\$entries as \$entry) {
                    \$copy = \$target . substr(\$entry->getPathname(), strlen(\$report));
                    \$entry->isDir() ? mkdir(\$copy) : copy(\$entry->getPathname(), \$copy);
                }
            }
        }

        echo 'XDEBUG_MODE=' . getenv('XDEBUG_MODE') . "\\n";
        echo "Tests: 2 passed\\n";
        exit({$exitCode});

        PHP;
}

/**
 * The files of models under app/Models, each source written without its opening tag, its
 * namespace and the imports the models share.
 *
 * @param array<string, string> $sources class name => source
 *
 * @return array<string, string> path relative to the project => contents
 */
function modelFiles(array $sources, string $namespace = 'App\Models'): array
{
    $files = [];

    foreach ($sources as $name => $source) {
        $files["app/Models/{$name}.php"] = "<?php\n\nnamespace {$namespace};\n\n"
            . "use Carbon\\Carbon;\nuse Illuminate\\Database\\Eloquent\\Casts\\Attribute;\n"
            . "use Illuminate\\Database\\Eloquent\\Model;\nuse Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;\n\n{$source}\n";
    }

    return $files;
}

/**
 * Runs the read on the project and the class index of the models, in a project made for the
 * call and removed after it.
 *
 * @template TResult
 *
 * @param array<string, string> $sources as {@see modelFiles()} takes them
 * @param Closure(Project, ClassIndex): TResult $read
 *
 * @return TResult
 */
function withModelClasses(array $sources, Closure $read): mixed
{
    $root = temporaryProject(modelFiles($sources));

    try {
        $project = services()->projectLoader()->load($root);

        return $read($project, services()->classIndexer()->index($project, new Diagnostics()->scope('classes')));
    } finally {
        removeDirectory($root);
    }
}

/**
 * The accessor Nexus finds for an attribute of App\Models\Post among the models.
 *
 * @param array<string, string> $sources as {@see modelFiles()} takes them
 */
function findAccessor(array $sources, string $attribute): ?Accessor
{
    return withModelClasses($sources, static fn(Project $project, ClassIndex $classes): ?Accessor => services()->accessors()->find($project, $classes, 'App\Models\Post', $attribute));
}

/**
 * The attributes Nexus reads App\Models\PostResource taking from what it wraps, among the
 * classes of app/Models.
 *
 * @param array<string, string> $sources as {@see modelFiles()} takes them
 */
function readResourceAttributes(array $sources): NamedAttributes
{
    return withModelClasses($sources, static fn(Project $project, ClassIndex $classes): NamedAttributes => services()->resourceAttributes()->of($project, $classes, 'App\Models\PostResource'));
}

/**
 * The JSON object Nexus reads App\Models\PostResource giving, among the classes of app/Models.
 *
 * @param array<string, string> $sources as {@see modelFiles()} takes them
 */
function readResourceFields(array $sources): ObjectValue
{
    return withModelClasses($sources, static fn(Project $project, ClassIndex $classes): ObjectValue => services()->resourceFields()->of($project, $classes, 'App\Models\PostResource'));
}

/**
 * @return list<string> each field of the object as "key at location", then why the object may
 *                      have others, as "doubt at location: reason"
 */
function describeFields(ObjectValue $object): array
{
    $doubt = $object->doubt;

    return [
        ...array_map(static fn(ResourceField $field): string => "{$field->key()} at {$field->location}", $object->fields),
        ...($doubt === null ? [] : ['doubt' . ($doubt->location === null ? '' : " at {$doubt->location}") . ": {$doubt->reason}"]),
    ];
}

/**
 * Whether the JSON is one the value tells, as json_decode() reads it with objects: a scalar of
 * the type, one member of a union, a list of the items, an object with each field it always
 * has, each field a value it tells, and no other unless it has a doubt (`[]` where it has no
 * field, as PHP writes an empty array), or what a resource gives.
 *
 * @param array<string, TypedValue> $resources the JSON of each resource a value may hold, by
 *                                             class
 */
function jsonConforms(FieldValue $value, mixed $json, array $resources = []): bool
{
    $conforms = static fn(FieldValue $value, mixed $json): bool => jsonConforms($value, $json, $resources);

    return match (true) {
        $value instanceof UnknownValue => true,
        $value instanceof UnionValue => array_any($value->members, static fn(FieldValue $member): bool => $conforms($member, $json)),
        $value instanceof ListValue => is_array($json) && array_is_list($json) && array_all($json, static fn(mixed $item): bool => $conforms($value->items, $item)),
        $value instanceof ObjectValue => ($json instanceof stdClass || $json === []) && objectConforms($value, (array) $json, $resources),
        $value instanceof ResourceValue => resourceConforms($value, $json, $resources),
        $value === ScalarValue::Integer => is_int($json),
        $value === ScalarValue::Number => is_int($json) || is_float($json),
        $value === ScalarValue::String => is_string($json),
        $value === ScalarValue::Boolean => is_bool($json),
        $value === ScalarValue::Null => $json === null,
        default => throw new LogicException("Nexus tells {$value->key()}, which is no JSON yet."),
    };
}

/**
 * @param array<string, mixed> $json the fields of a JSON object
 * @param array<string, TypedValue> $resources as jsonConforms() takes them
 */
function objectConforms(ObjectValue $object, array $json, array $resources = []): bool
{
    $named = array_map(static fn(ResourceField $field): string => $field->name, $object->fields);

    return ($object->doubt !== null || array_diff(array_keys($json), $named) === [])
        && array_all($object->fields, static fn(ResourceField $field): bool => array_key_exists($field->name, $json)
            ? jsonConforms($field->value, $json[$field->name], $resources)
            : $field->optional);
}

/**
 * Whether the JSON is what the resource gives: the JSON of its class, a list of those for a
 * collection, or null for one resource of what may be null.
 *
 * @param array<string, TypedValue> $resources as jsonConforms() takes them
 */
function resourceConforms(ResourceValue $resource, mixed $json, array $resources): bool
{
    $class = $resources[$resource->class] ?? throw new LogicException("Nexus tells no JSON of {$resource->class}.");
    $gives = static fn(mixed $item): bool => jsonConforms($class->value, $item, $resources);

    return $resource->collection
        ? is_array($json) && array_is_list($json) && array_all($json, $gives)
        : ($json === null && jsonConforms($resource->wraps, null)) || $gives($json);
}

/**
 * The soft delete column Nexus reads for App\Models\Post among the models.
 *
 * @param array<string, string> $sources as {@see modelFiles()} takes them
 */
function readSoftDeletes(array $sources): ModelSoftDeletes
{
    return withModelClasses($sources, static fn(Project $project, ClassIndex $classes): ModelSoftDeletes => services()->softDeletes()->of($project, $classes, 'App\Models\Post'));
}

/**
 * The timestamp columns Nexus reads for App\Models\Post among the models.
 *
 * @param array<string, string> $sources as {@see modelFiles()} takes them
 */
function readTimestamps(array $sources): ModelTimestamps
{
    return withModelClasses($sources, static fn(Project $project, ClassIndex $classes): ModelTimestamps => services()->timestamps()->of($project, $classes, 'App\Models\Post'));
}

/**
 * The attributes Nexus reads a default for in the `$attributes` of App\Models\Post among the
 * models.
 *
 * @param array<string, string> $sources as {@see modelFiles()} takes them
 */
function readAttributeDefaults(array $sources): NamedAttributes
{
    return withModelClasses($sources, static fn(Project $project, ClassIndex $classes): NamedAttributes => services()->propertyAttributes()->declared($project, $classes, 'App\Models\Post', AttributeProperty::Defaults));
}

/**
 * The attributes Nexus reads a default for in the `defaults()` of App\Models\Post among the
 * models.
 *
 * @param array<string, string> $sources as {@see modelFiles()} takes them
 */
function readDefaultsMethod(array $sources): NamedAttributes
{
    return withModelClasses($sources, static fn(Project $project, ClassIndex $classes): NamedAttributes => services()->attributeDefaults()->returned($project, $classes, 'App\Models\Post'));
}

/**
 * The fillable attributes Nexus reads for App\Models\Post among the models.
 *
 * @param array<string, string> $sources as {@see modelFiles()} takes them
 */
function readFillable(array $sources): NamedAttributes
{
    return withModelClasses($sources, static fn(Project $project, ClassIndex $classes): NamedAttributes => services()->fillable()->of($project, $classes, 'App\Models\Post'));
}

/**
 * The mutator Nexus finds for an attribute of App\Models\Post among the models.
 *
 * @param array<string, string> $sources as {@see modelFiles()} takes them
 */
function findMutator(array $sources, string $attribute): ?Mutator
{
    return withModelClasses($sources, static fn(Project $project, ClassIndex $classes): ?Mutator => services()->mutators()->find($project, $classes, 'App\Models\Post', $attribute));
}

/**
 * The connection Nexus says App\Models\Post queries among the models.
 *
 * @param array<string, string> $sources as {@see modelFiles()} takes them
 */
function readModelConnection(array $sources): ModelConnection
{
    return withModelClasses($sources, static fn(Project $project, ClassIndex $classes): ModelConnection => services()->eloquent()->connection($classes, 'App\Models\Post'));
}

/**
 * The cast Nexus says getCasts() gives the key of App\Models\Post among the models.
 *
 * @param array<string, string> $sources as {@see modelFiles()} takes them
 */
function readKeyCast(array $sources): KeyCast
{
    return withModelClasses($sources, static fn(Project $project, ClassIndex $classes): KeyCast => services()->keyCasts()->of($project, $classes, 'App\Models\Post'));
}

/**
 * The keys Nexus reads for the relation the method of App\Models\Post defines among the
 * models, by kind: each column, or null where Nexus cannot tell it.
 *
 * @param array<string, string> $sources as {@see modelFiles()} takes them
 *
 * @return array<string, string|null>
 */
function readRelationKeys(array $sources, string $method): array
{
    $keys = withModelClasses($sources, static fn(Project $project, ClassIndex $classes): array => services()->relationKeys()->of($classes, 'App\Models\Post'));
    $read = [];

    foreach ($keys as $key) {
        if ($key->relation === $method) {
            $read[$key->kind->value] = $key->column;
        }
    }

    return $read;
}

/**
 * The casts Nexus reads for App\Models\Post among the models.
 *
 * @param array<string, string> $sources as {@see modelFiles()} takes them
 */
function readCasts(array $sources): ModelCasts
{
    return withModelClasses($sources, static fn(Project $project, ClassIndex $classes): ModelCasts => services()->casts()->of($project, $classes, 'App\Models\Post'));
}

/**
 * Loads the files of one case into PHP under a namespace of their own, so that the cases do
 * not clash, and makes a Post.
 *
 * @param array<string, string> $sources as {@see modelFiles()} takes them
 * @param string $suite the conformance test, which names the namespace
 */
function conformanceModel(array $sources, string $suite): Model
{
    $namespace = "Nexus\\Tests\\Conformance\\{$suite}\\Case" . md5(serialize($sources));
    $directory = temporaryDirectory();
    writeFiles($directory, modelFiles($sources, $namespace));
    $autoload = static function (string $class) use ($namespace, $directory): void {
        $file = "{$directory}/app/Models/" . substr($class, strlen($namespace) + 1) . '.php';

        if (str_starts_with($class, "{$namespace}\\") && is_file($file)) {
            require_once $file;
        }
    };

    spl_autoload_register($autoload);

    try {
        // Every file, so that a class Eloquent looks up later, such as the enum of a cast, is loaded.
        foreach (array_keys($sources) as $name) {
            class_exists("{$namespace}\\{$name}");
        }

        $class = "{$namespace}\\Post";
        $post = new $class();
    } finally {
        spl_autoload_unregister($autoload);
        removeDirectory($directory);
    }

    if (! $post instanceof Model) {
        throw new LogicException("{$class} is not a model.");
    }

    return $post;
}

/**
 * The files the cast type cases read: a string enum, an int enum and a pure one, a cast class
 * that gives a default for null, and a Post without casts.
 *
 * @return array<string, string> as {@see modelFiles()} takes them
 */
function castTypeFiles(): array
{
    return [
        'Status' => "enum Status: string\n{\n    case Draft = 'draft';\n}",
        'Rank' => "enum Rank: int\n{\n    case First = 1;\n}",
        'Side' => "enum Side\n{\n    case Left;\n}",
        'CastableStatus' => "enum CastableStatus: string implements \\Illuminate\\Contracts\\Database\\Eloquent\\Castable\n{\n    case Draft = 'draft';\n\n"
            . "    public static function castUsing(array \$arguments): MoneyCast\n    {\n        return new MoneyCast();\n    }\n}",
        'MoneyCast' => "final class MoneyCast implements \\Illuminate\\Contracts\\Database\\Eloquent\\CastsAttributes\n{\n"
            . "    public function get(\$model, string \$key, mixed \$value, array \$attributes): string\n    {\n        return \$value ?? '0.00';\n    }\n\n"
            . "    public function set(\$model, string \$key, mixed \$value, array \$attributes): mixed\n    {\n        return \$value;\n    }\n}",
        'Post' => 'class Post extends Model {}',
    ];
}

/**
 * The files of a declared type case: those of the cast type cases, with a Post whose value()
 * declares the type and returns the value.
 *
 * @return array<string, string> as {@see modelFiles()} takes them
 */
function typeJsonFiles(string $type, string $value): array
{
    return [...castTypeFiles(), 'Post' => "class Post extends Model\n{\n    public function value(): {$type}\n    {\n        return {$value};\n    }\n}"];
}

/**
 * The JSON Nexus says a value of the type value() declares gives, among
 * {@see typeJsonFiles()}.
 */
function typeJsonOf(string $type, string $value): FieldValue
{
    return withModelClasses(typeJsonFiles($type, $value), static function (Project $project, ClassIndex $classes): FieldValue {
        $method = services()->classSource()->method($project, $classes->find('App\Models\Post') ?? throw new LogicException('No Post.'), 'value');

        return services()->typeJson()->of($classes, $method?->returnType ?? throw new LogicException('value() declares no type.'));
    });
}

/**
 * Whether Nexus knows that Eloquent reads NULL through the cast as null, among
 * {@see castTypeFiles()}.
 */
function castKeepsNull(string $cast): bool
{
    return withModelClasses(castTypeFiles(), static fn(Project $project, ClassIndex $classes): bool => services()->castTypes()->keepsNull($classes, $cast));
}

/**
 * Runs the statements of a migration's up() on an in-memory SQLite database that Eloquent
 * uses, then the given code.
 *
 * @template TResult
 *
 * @param string $schema as checkProject() takes it
 * @param Closure(Connection): TResult $run
 *
 * @return TResult
 */
function withRealDatabase(string $schema, Closure $run): mixed
{
    $capsule = new Capsule();
    $capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
    $capsule->bootEloquent();
    $container = $capsule->getContainer();
    $container->instance('db', $capsule->getDatabaseManager());
    $container->bind('db.schema', static fn(): SchemaBuilder => $capsule->getConnection()->getSchemaBuilder());
    $migration = temporaryDirectory() . '/migration.php';
    file_put_contents($migration, "<?php\n\nuse Illuminate\\Database\\Schema\\Blueprint;\nuse Illuminate\\Support\\Facades\\DB;\nuse Illuminate\\Support\\Facades\\Schema;\n\n"
        . "return new class {\n    public function up(): void\n    {\n{$schema}\n    }\n};\n");
    Facade::clearResolvedInstances();
    Facade::setFacadeApplication($container);

    try {
        (require $migration)->up();

        return $run($capsule->getConnection());
    } finally {
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);
        removeDirectory(dirname($migration));
    }
}

/**
 * The migration of the dropped column checks' cases: posts gets title, summary, status,
 * options, abstract and timestamps, then loses summary and options to a drop, at line 19 of
 * the migration checkProject() writes, and status to a rename, at line 20. Every column is
 * nullable, so that a model saves without values.
 */
const DROPPED_COLUMNS_SCHEMA = <<<'PHP'
            Schema::create('posts', function (Blueprint $table) {
                $table->id();
                $table->string('title')->nullable();
                $table->string('summary')->nullable();
                $table->string('status')->nullable();
                $table->json('options')->nullable();
                $table->string('abstract')->nullable();
                $table->timestamps();
            });
            Schema::table('posts', function (Blueprint $table) {
                $table->dropColumn(['summary', 'options']);
                $table->renameColumn('status', 'state');
            });
    PHP;

/**
 * The one migration of a project the tests build, whose up() holds the statements.
 *
 * @param string $schema the statements inside `Schema::create()` or `Schema::table()` calls of
 *                       the migration's up()
 *
 * @return array<string, string> the file by its path, as temporaryProject() takes it
 */
function schemaMigration(string $schema): array
{
    return [
        'database/migrations/2025_01_01_000000_create_tables.php' => "<?php\n\nuse Illuminate\\Database\\Schema\\Blueprint;\nuse Illuminate\\Support\\Facades\\Schema;\n\n"
            . "return new class {\n    public function up(): void\n    {\n{$schema}\n    }\n};\n",
    ];
}

/**
 * Reads the analysis `check` makes of a project of one migration and the given models, while
 * the project is there to read.
 *
 * @param string $schema the statements inside `Schema::create()` or `Schema::table()` calls of
 *                       the migration's up()
 * @param array<string, string> $models as modelFiles() takes them
 * @param array<string, string> $files other files of the project, by path
 */
function withAnalysis(string $schema, array $models, Closure $read, array $files = []): mixed
{
    $root = temporaryProject([...schemaMigration($schema), ...modelFiles($models), ...$files]);

    try {
        return $read(services()->checkAnalyzer()->analyze(services()->projectLoader()->load($root)));
    } finally {
        removeDirectory($root);
    }
}

/**
 * The JSON Nexus says the attribute of App\Models\Post of the attribute cases gives.
 */
function readAttributeJson(string $attribute): TypedValue
{
    return withAnalysis(ATTRIBUTE_JSON_SCHEMA, ATTRIBUTE_JSON_MODELS, static function (AnalysisResult $analysis) use ($attribute): TypedValue {
        $node = array_find($analysis->graph->nodes(NodeKind::Model), static fn(Node $model): bool => $model->label === 'App\Models\Post');
        $model = services()->modelReader()->read($analysis, $node ?? throw new LogicException('No model App\Models\Post.'), services()->databaseDrivers()->of($analysis->project));

        return services()->attributeJson()->of($analysis, $model, $attribute);
    }, ['config/database.php' => ATTRIBUTE_JSON_CONFIG]);
}

/**
 * The contract Nexus reads for the resources of the contract cases.
 */
function readApiContract(): ApiContract
{
    return withAnalysis(
        ATTRIBUTE_JSON_SCHEMA,
        [...ATTRIBUTE_JSON_MODELS, ...RESOURCE_JSON_RESOURCES],
        static fn(AnalysisResult $analysis): ApiContract => services()->contractReader()->read($analysis),
        ['config/database.php' => ATTRIBUTE_JSON_CONFIG],
    );
}

/**
 * Runs `contract` on a project of the contract cases, with a resource tied to no model, on
 * SQLite.
 *
 * @param array<string, string|bool> $input the options of the command
 */
function runContract(array $input = []): CommandTester
{
    $root = temporaryProject([
        ...schemaMigration(ATTRIBUTE_JSON_SCHEMA),
        ...modelFiles([...ATTRIBUTE_JSON_MODELS, ...RESOURCE_JSON_RESOURCES, ...RESOURCE_JSON_UNTIED]),
        'config/database.php' => ATTRIBUTE_JSON_CONFIG,
    ]);

    try {
        $tester = new CommandTester(new Application()->find('contract'));
        $tester->execute(['path' => $root, ...$input], ['decorated' => false, 'capture_stderr_separately' => true]);

        return $tester;
    } finally {
        removeDirectory($root);
    }
}

/**
 * Loads a post with an author, two comments and a value in each column, and one with null
 * wherever a column allows it, and writes the PostResource and the NoteResource of each as a
 * response does.
 *
 * @return array<string, list<mixed>> the JSON of each post by the class Nexus knows the
 *                                    resource by, decoded with objects
 */
function contractJsonForReal(): array
{
    return withRealDatabase(ATTRIBUTE_JSON_SCHEMA, static function (Connection $connection): array {
        $connection->table('users')->insert(['name' => 'Ann']);
        $connection->table('posts')->insert([
            ['user_id' => 1, 'title' => 'A title', 'summary' => 'A summary', 'published' => true, 'price' => 9.99, 'views' => 3,
                'options' => '{"pinned":true}', 'status' => 'draft', 'created_at' => '2025-01-01 00:00:00', 'updated_at' => '2025-01-01 00:00:00', 'deleted_at' => null],
            ['user_id' => null, 'title' => 'B title', 'summary' => null, 'published' => false, 'price' => null, 'views' => 0,
                'options' => null, 'status' => null, 'created_at' => null, 'updated_at' => null, 'deleted_at' => null],
        ]);
        $connection->table('comments')->insert([['post_id' => 1], ['post_id' => 1]]);
        $post = conformanceModel([...ATTRIBUTE_JSON_MODELS, ...RESOURCE_JSON_RESOURCES], 'Contract');
        $namespace = substr($post::class, 0, (int) strrpos($post::class, '\\'));
        $posts = $post->newQuery()->orderBy('id')->get();
        $classes = ['App\Models\PostResource', 'App\Models\NoteResource'];
        // A nested resource resolves itself with the request the container gives.
        $request = Request::create('/');
        Container::getInstance()->instance('request', $request);

        try {
            return array_combine($classes, array_map(
                static fn(string $class): array => $posts->map(static fn(object $post): mixed => responseJson($namespace . strrchr($class, '\\'), $post, $request))->all(),
                $classes,
            ));
        } finally {
            Container::getInstance()->forgetInstance('request');
        }
    });
}

/**
 * The JSON a resource gives around a model, written as a response writes it and decoded with
 * objects.
 *
 * @param string $resource the class of the resource
 */
function responseJson(string $resource, object $model, Request $request): mixed
{
    $instance = new $resource($model);

    return $instance instanceof JsonResource ? json_decode((string) json_encode($instance->resolve($request))) : throw new LogicException("{$resource} is no resource.");
}

/**
 * An object of the fields, as the tests of the contract write one: each value by the name of
 * its field, `?` after the name of a field the JSON may lack.
 *
 * @param array<string, FieldValue> $fields
 * @param string $file where each field is given, at line 1
 */
function jsonObject(array $fields = [], ?Doubt $doubt = null, string $file = 'app/Http/Resources/Resource.php'): ObjectValue
{
    return new ObjectValue(array_map(
        static fn(string $name, FieldValue $value): ResourceField => new ResourceField(rtrim($name, '?'), $value, str_ends_with($name, '?'), new SourceLocation($file, 1)),
        array_map(strval(...), array_keys($fields)),
        array_values($fields),
    ), $doubt);
}

/**
 * A resource of the class a field holds, around a model it loads, or a collection of them:
 * one resource gives null where the model may be null.
 */
function resourceOf(string $class, bool $collection = false, bool $nullable = false): ResourceValue
{
    $model = jsonObject(doubt: new Doubt('The test does not tell the fields of the model.'));

    return new ResourceValue($class, $collection, match (true) {
        $collection => new ListValue($model),
        $nullable => UnionValue::of($model, ScalarValue::Null),
        default => $model,
    });
}

/**
 * Checks a project of one migration and the given models.
 *
 * @param string $schema the statements inside `Schema::create()` or `Schema::table()` calls of
 *                       the migration's up()
 * @param array<string, string> $models as modelFiles() takes them
 * @param string|null $check the only check whose findings and diagnostics to give, null for
 *                           those of every check
 *
 * @return list<string> each finding as "location: message (evidence)", then each diagnostic of
 *                      the checks
 */
function checkProject(string $schema, array $models, ?string $check = null): array
{
    $result = withAnalysis($schema, $models, static fn(AnalysisResult $analysis): CheckResult => services()->checker()->check($analysis));

    $findings = array_filter($result->findings, static fn(Finding $finding): bool => $check === null || $finding->check === $check);
    $diagnostics = array_filter($result->checkDiagnostics(), static fn(Diagnostic $diagnostic): bool => $check === null || $diagnostic->source === $check);

    return [
        ...array_map(static fn(Finding $finding): string => "{$finding->location}: {$finding->message} ({$finding->evidence})", array_values($findings)),
        ...describeDiagnostics(array_values($diagnostics)),
    ];
}

/**
 * The code of App\Models\PostResource, tied to Post by its @mixin tag, whose toArray() gives
 * the entries.
 *
 * @param string $entries the entries of the array toArray() returns, as code
 */
function resourceReading(string $entries): string
{
    return "/**\n * @mixin Post\n */\nclass PostResource extends \\Illuminate\\Http\\Resources\\Json\\JsonResource\n{\n"
        . "    public function toArray(\\Illuminate\\Http\\Request \$request): array\n    {\n        return [{$entries}];\n    }\n}";
}

/**
 * Runs one of the dropped column checks on a project of the migration of
 * {@see DROPPED_COLUMNS_SCHEMA} and the given models.
 *
 * @param array<string, string> $models as modelFiles() takes them
 *
 * @return list<string> as checkProject() gives them
 */
function checkDroppedColumns(string $check, array $models): array
{
    return checkProject(DROPPED_COLUMNS_SCHEMA, $models, $check);
}
