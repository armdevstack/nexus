<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Graph\SourceLocation;
use Nexus\Php\Ast;
use Nexus\Php\ClassIndex;
use Nexus\Php\ClassInfo;
use Nexus\Php\ClassSource;
use Nexus\Php\PhpFileParser;
use Nexus\Php\UnparsableFile;
use Nexus\Project\Project;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Name;
use PhpParser\NodeFinder;

/**
 * Tells where Laravel discovers the listeners of the project. An application built by
 * `Application::configure()` in `bootstrap/app.php` registers the framework's event service
 * provider, which discovers them in `app/Listeners`, or in the directories `withEvents()` gives,
 * unless `withEvents(false)` turns it off. A provider of the project that extends it discovers
 * only when its `shouldDiscoverEvents()` returns `true`, in the directories its
 * `discoverEventsWithin()` returns, else in the same ones. A call to
 * `DiscoverEvents::guessClassNamesUsing()` in `bootstrap/app.php` or a service provider of
 * the project is where it is told how to guess the class of each file.
 */
final readonly class EventDiscoveryPaths
{
    private const string BOOTSTRAP = 'bootstrap/app.php';

    /**
     * The directory Laravel discovers listeners in unless told otherwise.
     */
    private const string DEFAULT_DIRECTORY = 'app/Listeners';

    private const string APPLICATION = 'illuminate\foundation\application';

    private const string CONFIGURE = 'configure';

    private const string WITH_EVENTS = 'withevents';

    private const string PROVIDER = 'illuminate\foundation\support\providers\eventserviceprovider';

    private const string SHOULD_DISCOVER = 'shouldDiscoverEvents';

    private const string DIRECTORIES = 'discoverEventsWithin';

    private const string SERVICE_PROVIDER = 'illuminate\support\serviceprovider';

    private const string DISCOVER_EVENTS = 'illuminate\foundation\events\discoverevents';

    private const string GUESS = 'guessclassnamesusing';

    /**
     * @param PhpFileParser $parser parses `bootstrap/app.php`
     * @param ClassSource $source reads the methods of the providers
     * @param PathExpressions $paths reads a directory the code writes
     */
    public function __construct(
        private PhpFileParser $parser,
        private ClassSource $source,
        private PathExpressions $paths,
    ) {}

    /**
     * Notes nothing itself: the directories, and the places whose directories or choice to
     * discover it cannot read, go to the caller.
     */
    public function read(ClassIndex $classes, Project $project): EventDiscovery
    {
        $application = $this->application($project) ?? new EventDiscovery();
        $directories = $application->directories;
        $unread = $application->unread;
        $shared = $application->directories !== [] ? $application->directories : [self::DEFAULT_DIRECTORY];

        $guessers = $application->guessers;

        foreach ($classes->all() as $class) {
            $provider = $this->isProvider($class, $classes) ? $this->provider($class, $classes, $project, $shared) : null;
            array_push($directories, ...$provider->directories ?? []);
            array_push($unread, ...$provider->unread ?? []);
            array_push($guessers, ...$this->guessersIn($class, $classes, $project));
        }

        return new EventDiscovery(array_values(array_unique($directories)), $unread, $guessers);
    }

    /**
     * @return list<SourceLocation> each call in a service provider of the project, its traits
     *                              included, that gives `DiscoverEvents` a callback to guess
     *                              class names with
     */
    private function guessersIn(ClassInfo $class, ClassIndex $classes, Project $project): array
    {
        if (! in_array(self::SERVICE_PROVIDER, array_map(strtolower(...), $classes->ancestors($class->name)), true)) {
            return [];
        }

        $declarations = array_map(fn(ClassInfo $part): array => [$part->location->file, $this->source->declaration($project, $part)], $classes->composition($class));

        return array_merge(...array_map(static fn(array $declaration): array => self::guessers($declaration[1] === null ? [] : [$declaration[1]], $declaration[0]), $declarations));
    }

    /**
     * @param array<Node> $nodes
     *
     * @return list<SourceLocation> each call to `DiscoverEvents::guessClassNamesUsing()` there
     */
    private static function guessers(array $nodes, string $file): array
    {
        $calls = new NodeFinder()->find($nodes, static fn(Node $node): bool => $node instanceof StaticCall
            && $node->class instanceof Name
            && $node->class->toLowerString() === self::DISCOVER_EVENTS
            && strtolower(Ast::methodName($node) ?? '') === self::GUESS);

        return array_values(array_map(static fn(Node $call): SourceLocation => new SourceLocation($file, $call->getStartLine()), $calls));
    }

    /**
     * @return EventDiscovery|null where the framework's provider discovers, as
     *                             `bootstrap/app.php` configures it, and where the file sets
     *                             how to guess class names; unread where the file cannot be
     *                             parsed; null when the file neither builds the application
     *                             with `Application::configure()` nor sets that
     */
    private function application(Project $project): ?EventDiscovery
    {
        $code = $project->read(self::BOOTSTRAP);

        try {
            $statements = $code === null ? [] : $this->parser->parseCode($code);
        } catch (UnparsableFile $error) {
            return new EventDiscovery(unread: [new SourceLocation(self::BOOTSTRAP, $error->sourceLine)]);
        }

        $finder = new NodeFinder();

        $guessers = self::guessers($statements, self::BOOTSTRAP);

        if ($finder->findFirst($statements, $this->isConfigure(...)) === null) {
            return $guessers === [] ? null : new EventDiscovery(guessers: $guessers);
        }

        $withEvents = $finder->findFirst($statements, static fn(Node $node): bool => $node instanceof MethodCall && strtolower(Ast::methodName($node) ?? '') === self::WITH_EVENTS);
        $discover = $withEvents instanceof MethodCall ? Ast::argument($withEvents, 0, 'discover') : null;

        $discovery = match (true) {
            $discover === null, Ast::bool($discover) === true => new EventDiscovery([self::DEFAULT_DIRECTORY]),
            Ast::bool($discover) === false => new EventDiscovery(),
            default => $this->listed($discover, self::BOOTSTRAP, [self::DEFAULT_DIRECTORY]),
        };

        return new EventDiscovery($discovery->directories, $discovery->unread, $guessers);
    }

    private function isConfigure(Node $node): bool
    {
        return $node instanceof StaticCall
            && $node->class instanceof Name
            && $node->class->toLowerString() === self::APPLICATION
            && strtolower(Ast::methodName($node) ?? '') === self::CONFIGURE;
    }

    /**
     * Whether the class is a concrete provider of the project that extends the framework's
     * event service provider.
     */
    private function isProvider(ClassInfo $class, ClassIndex $classes): bool
    {
        return ! $class->isAbstract && in_array(self::PROVIDER, array_map(strtolower(...), $classes->ancestors($class->name)), true);
    }

    /**
     * @param list<string> $shared the directories of the framework's provider, which one that
     *                             does not name its own discovers in
     */
    private function provider(ClassInfo $class, ClassIndex $classes, Project $project, array $shared): EventDiscovery
    {
        $owner = $classes->declaringPart($class->name, self::SHOULD_DISCOVER);
        $method = $owner === null ? null : $this->source->method($project, $owner, self::SHOULD_DISCOVER);
        $discovers = $method === null ? false : Ast::bool(Ast::returnedAtEnd($method));

        if ($discovers === null) {
            return new EventDiscovery(unread: array_filter([$owner->methodLocation(self::SHOULD_DISCOVER)]));
        }

        if (! $discovers) {
            return new EventDiscovery();
        }

        $within = $classes->declaringPart($class->name, self::DIRECTORIES);
        $directories = $within === null ? null : $this->source->method($project, $within, self::DIRECTORIES);

        return $within === null || $directories === null
            ? new EventDiscovery($shared)
            : $this->listed(Ast::returnedAtEnd($directories), $within->location->file, $shared, $within->methodLocation(self::DIRECTORIES));
    }

    /**
     * @param list<string> $empty the directories an empty list stands for, as Laravel falls
     *                            back on them
     */
    private function listed(?Expr $list, string $file, array $empty, ?SourceLocation $at = null): EventDiscovery
    {
        if (! $list instanceof Array_) {
            return new EventDiscovery(unread: [$at ?? new SourceLocation($file, $list?->getStartLine() ?? 1)]);
        }

        $directories = [];
        $unread = [];

        foreach ($list->items as $item) {
            $directory = $this->paths->relative($item->value, $file);

            if ($directory === null) {
                $unread[] = new SourceLocation($file, $item->getStartLine());
            } else {
                $directories[] = $directory;
            }
        }

        return new EventDiscovery($list->items === [] ? $empty : $directories, $unread);
    }
}
