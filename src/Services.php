<?php

declare(strict_types=1);

namespace Nexus;

use Nexus\Analysis\Analyzer;
use Nexus\Analysis\LaravelCodeReader;
use Nexus\Analysis\ModelTables;
use Nexus\Analysis\PlainCodeReader;
use Nexus\Api\AttributeJson;
use Nexus\Api\ContractComparer;
use Nexus\Api\ContractComparisons;
use Nexus\Api\ContractReader;
use Nexus\Api\MemberJson;
use Nexus\Api\ModelReader;
use Nexus\Api\RelatedJson;
use Nexus\Api\ResourceJson;
use Nexus\Api\StoredJson;
use Nexus\Check\BaselineFile;
use Nexus\Check\Checker;
use Nexus\Check\Contract\DroppedColumnDefaultCheck;
use Nexus\Check\Contract\DroppedColumnFillableCheck;
use Nexus\Check\Contract\DroppedColumnResourceCheck;
use Nexus\Check\Contract\DroppedColumns;
use Nexus\Check\Contract\MissingColumnDoubts;
use Nexus\Check\Contract\MissingRelationKeyColumnCheck;
use Nexus\Check\Contract\MissingSoftDeleteColumnCheck;
use Nexus\Check\Contract\MissingTimestampColumnCheck;
use Nexus\Check\Contract\NullableColumnAccessorCheck;
use Nexus\Check\Contract\NullableColumnPropertyCheck;
use Nexus\Check\Contract\NullableColumns;
use Nexus\Check\Contract\NullablePropertyTags;
use Nexus\Check\Contract\RenamedColumnCastCheck;
use Nexus\Check\SettingsFile;
use Nexus\Coverage\CoverageRecorder;
use Nexus\Coverage\CoverageReport;
use Nexus\Coverage\CoverageXml;
use Nexus\Coverage\PestNames;
use Nexus\Coverage\TestFileClasses;
use Nexus\Coverage\TestFinder;
use Nexus\Discovery\Action\ActionCollector;
use Nexus\Discovery\Job\JobCollector;
use Nexus\Discovery\Listener\ListenerCollector;
use Nexus\Discovery\Migration\Blueprint\BlueprintParser;
use Nexus\Discovery\Migration\Blueprint\ColumnDefinition;
use Nexus\Discovery\Migration\Blueprint\ForeignKeyDefinition;
use Nexus\Discovery\Migration\Blueprint\Method\AddColumnMethod;
use Nexus\Discovery\Migration\Blueprint\Method\ColumnTypeMethod;
use Nexus\Discovery\Migration\Blueprint\Method\DropColumnMethod;
use Nexus\Discovery\Migration\Blueprint\Method\DropForeignIdForMethod;
use Nexus\Discovery\Migration\Blueprint\Method\DropForeignMethod;
use Nexus\Discovery\Migration\Blueprint\Method\DropShortcutMethod;
use Nexus\Discovery\Migration\Blueprint\Method\ForeignIdForMethod;
use Nexus\Discovery\Migration\Blueprint\Method\ForeignMethod;
use Nexus\Discovery\Migration\Blueprint\Method\IdMethod;
use Nexus\Discovery\Migration\Blueprint\Method\IgnoredMethod;
use Nexus\Discovery\Migration\Blueprint\Method\MorphsMethod;
use Nexus\Discovery\Migration\Blueprint\Method\RememberTokenMethod;
use Nexus\Discovery\Migration\Blueprint\Method\RenameColumnMethod;
use Nexus\Discovery\Migration\Blueprint\Method\SoftDeletesMethod;
use Nexus\Discovery\Migration\Blueprint\Method\TableCommandMethod;
use Nexus\Discovery\Migration\Blueprint\Method\TimestampsMethod;
use Nexus\Discovery\Migration\MigrationCollector;
use Nexus\Discovery\Migration\MigrationFinder;
use Nexus\Discovery\Migration\MigrationParser;
use Nexus\Discovery\Migration\RawSql;
use Nexus\Discovery\Migration\SchemaCallFinder;
use Nexus\Discovery\Model\ModelCollector;
use Nexus\Discovery\ModelUses;
use Nexus\Discovery\Resource\CodeFiles;
use Nexus\Discovery\Resource\ResourceCollector;
use Nexus\Discovery\Route\ArtisanRouteSource;
use Nexus\Discovery\Route\RouteCollector;
use Nexus\Impact\AnonymousComponentPathsReader;
use Nexus\Impact\BladeViewsReader;
use Nexus\Impact\CastedModelsReader;
use Nexus\Impact\ChangeLocator;
use Nexus\Impact\ComponentsReader;
use Nexus\Impact\ConfigFileChanges;
use Nexus\Impact\ConfigReadersReader;
use Nexus\Impact\Diff\UnifiedDiff;
use Nexus\Impact\GitChangeSource;
use Nexus\Impact\ImpactAnalyzer;
use Nexus\Impact\Propagator;
use Nexus\Impact\RouteFileChanges;
use Nexus\Impact\TestSelector;
use Nexus\Impact\ViewCallsReader;
use Nexus\Impact\ViewFileChanges;
use Nexus\Impact\ViewRenderersReader;
use Nexus\Impact\ViewSources;
use Nexus\Impact\ViewsReader;
use Nexus\Index\Index;
use Nexus\Index\SqliteIndex;
use Nexus\Laravel\Accessors;
use Nexus\Laravel\AnonymousComponentPaths;
use Nexus\Laravel\ApiResources;
use Nexus\Laravel\AttributeDefaults;
use Nexus\Laravel\AttributeHandling;
use Nexus\Laravel\Authorizations;
use Nexus\Laravel\Bindings;
use Nexus\Laravel\BladeCalls;
use Nexus\Laravel\BladeComponents;
use Nexus\Laravel\BladeDirectives;
use Nexus\Laravel\BladeReferences;
use Nexus\Laravel\BladeSource;
use Nexus\Laravel\CastJson;
use Nexus\Laravel\Casts;
use Nexus\Laravel\CastTypes;
use Nexus\Laravel\CastValues;
use Nexus\Laravel\ClassJson;
use Nexus\Laravel\ClassRoles;
use Nexus\Laravel\ColumnJson;
use Nexus\Laravel\ComponentTemplates;
use Nexus\Laravel\ConfigFileReader;
use Nexus\Laravel\ConfigReads;
use Nexus\Laravel\ContainerHelpers;
use Nexus\Laravel\DatabaseDrivers;
use Nexus\Laravel\DateJson;
use Nexus\Laravel\DateMembers;
use Nexus\Laravel\DiscoveredListeners;
use Nexus\Laravel\DispatchCalls;
use Nexus\Laravel\Eloquent;
use Nexus\Laravel\EloquentAttribute;
use Nexus\Laravel\EnumMembers;
use Nexus\Laravel\EventDiscoveryPaths;
use Nexus\Laravel\EventDispatcher;
use Nexus\Laravel\EventRegistrations;
use Nexus\Laravel\ExpressionJson;
use Nexus\Laravel\Facades;
use Nexus\Laravel\Fillable;
use Nexus\Laravel\FunctionJson;
use Nexus\Laravel\HandlerMethods;
use Nexus\Laravel\KeyCasts;
use Nexus\Laravel\LaravelCalls;
use Nexus\Laravel\LivewireComponents;
use Nexus\Laravel\MiddlewareAliases;
use Nexus\Laravel\ModelEventClasses;
use Nexus\Laravel\ModelEventClosures;
use Nexus\Laravel\ModelEventsReader;
use Nexus\Laravel\ModelRelations;
use Nexus\Laravel\ModelWrites;
use Nexus\Laravel\Mutators;
use Nexus\Laravel\Naming;
use Nexus\Laravel\ObserverRegistrations;
use Nexus\Laravel\PathExpressions;
use Nexus\Laravel\ProjectContainerReader;
use Nexus\Laravel\ProjectEventsReader;
use Nexus\Laravel\PropertyAttributes;
use Nexus\Laravel\QueryColumns;
use Nexus\Laravel\QueryResults;
use Nexus\Laravel\Registrations;
use Nexus\Laravel\RelationKeys;
use Nexus\Laravel\RequestLifecycle;
use Nexus\Laravel\ResourceAttributes;
use Nexus\Laravel\ResourceCreations;
use Nexus\Laravel\ResourceFields;
use Nexus\Laravel\ResourceMethods;
use Nexus\Laravel\ResourceRoutes;
use Nexus\Laravel\ResourceValues;
use Nexus\Laravel\RouteActions;
use Nexus\Laravel\RouteFileReader;
use Nexus\Laravel\RowWrites;
use Nexus\Laravel\ServiceContainer;
use Nexus\Laravel\SoftDeletes;
use Nexus\Laravel\StorageJson;
use Nexus\Laravel\Timestamps;
use Nexus\Laravel\TypeJson;
use Nexus\Laravel\ViewNames;
use Nexus\Laravel\ViewRenders;
use Nexus\Laravel\ViewText;
use Nexus\Php\ClassIndexer;
use Nexus\Php\ClassSource;
use Nexus\Php\DocCommentParser;
use Nexus\Php\DocMixins;
use Nexus\Php\DocNullability;
use Nexus\Php\DocProperties;
use Nexus\Php\ParsedFiles;
use Nexus\Php\PhpFileParser;
use Nexus\Php\ReturnedArrays;
use Nexus\Php\ShapeReader;
use Nexus\Php\StringStart;
use Nexus\Php\Unroller;
use Nexus\Php\VariableWrites;
use Nexus\Project\Artisan;
use Nexus\Project\BaseRevision;
use Nexus\Project\BoundedCommand;
use Nexus\Project\Directories;
use Nexus\Project\Git;
use Nexus\Project\JsonFile;
use Nexus\Project\PhpFiles;
use Nexus\Project\ProjectLoader;
use Nexus\Project\TestSuite;
use Nexus\Rules\RulesFile;

/**
 * The composition root: the only place that creates services and connects them.
 */
final readonly class Services
{
    private const float GIT_TIMEOUT_SECONDS = 60.0;

    private const float PHP_PROBE_TIMEOUT_SECONDS = 30.0;

    /**
     * The syntax trees of the files a run read most lately, which every reader of class
     * source shares, so that a model, its traits and parents are not parsed again for each
     * check.
     */
    private ParsedFiles $parsed;

    /**
     * @param float $artisanTimeoutSeconds how long an artisan command of the project may run
     *                                     before it is stopped
     */
    public function __construct(
        private float $artisanTimeoutSeconds = 120.0,
    ) {
        $this->parsed = new ParsedFiles();
    }

    /**
     * Reads the declarations of project classes, through the trees the run shares.
     */
    public function classSource(): ClassSource
    {
        return new ClassSource(new PhpFileParser(), $this->parsed);
    }

    /**
     * Tells what a version of a view writes, to tell two versions apart.
     */
    public function viewText(): ViewText
    {
        return new ViewText(new BladeSource());
    }

    /**
     * Tells what Laravel takes a class of a project for: a job, a mail, a notification.
     */
    public function classRoles(): ClassRoles
    {
        return new ClassRoles();
    }

    /**
     * Tells the methods Laravel runs for an object code hands it, for a listener, of a
     * component a view renders, and of a Livewire component a route shows as a page.
     */
    public function handlerMethods(): HandlerMethods
    {
        return new HandlerMethods($this->classRoles());
    }

    /**
     * Tells how code reaches Laravel's service container and asks it for objects.
     */
    public function serviceContainer(): ServiceContainer
    {
        return new ServiceContainer();
    }

    /**
     * Tells the objects code asks Laravel's service container for.
     */
    public function containerHelpers(): ContainerHelpers
    {
        return new ContainerHelpers($this->serviceContainer());
    }

    /**
     * Reads a path the code of a project writes, as Laravel resolves it.
     */
    public function pathExpressions(): PathExpressions
    {
        return new PathExpressions($this->serviceContainer());
    }

    /**
     * Tells where Laravel discovers the listeners of a project.
     */
    public function eventDiscoveryPaths(): EventDiscoveryPaths
    {
        return new EventDiscoveryPaths(new PhpFileParser(), $this->classSource(), $this->pathExpressions());
    }

    /**
     * Loads the Laravel project at a path, refusing a directory that is not one.
     */
    public function projectLoader(): ProjectLoader
    {
        return new ProjectLoader();
    }

    /**
     * Stores the graph that `analyze` builds, for later commands to read.
     */
    public function index(): Index
    {
        return new SqliteIndex();
    }

    /**
     * Builds the whole graph of a project: migrations, models, routes through artisan, the
     * models each controller action, job and listener uses, and the API resources.
     */
    public function analyzer(): Analyzer
    {
        return new Analyzer($this->classIndexer(), [
            $this->migrationCollector(),
            $this->modelCollector(),
            $this->routeCollector(),
            $this->actionCollector(),
            $this->jobCollector(),
            $this->listenerCollector(),
            $this->resourceCollector(),
        ], $this->codeReader());
    }

    /**
     * Reads the code of a Laravel project with what Laravel does for it, before the collectors
     * that follow calls run.
     */
    public function codeReader(): LaravelCodeReader
    {
        return new LaravelCodeReader($this->classSource(), $this->frameworkCalls(), $this->projectContainerReader(), $this->projectEventsReader(), $this->handlerMethods(), $this->classRoles(), $this->modelWrites(), $this->apiResources());
    }

    /**
     * Tells the objects code asks Laravel's service container for, the models it finds with a
     * query and the objects it hands Laravel to run.
     */
    public function frameworkCalls(): LaravelCalls
    {
        return new LaravelCalls($this->containerHelpers(), new DispatchCalls(), $this->queryResults(), new ModelEventClosures(), $this->modelRelations());
    }

    /**
     * Reads what the service container of a project builds: its bindings and its facades.
     */
    public function projectContainerReader(): ProjectContainerReader
    {
        return new ProjectContainerReader($this->classSource(), new Bindings($this->serviceContainer(), $this->containerHelpers(), new Unroller(new VariableWrites())), new Facades());
    }

    /**
     * Tells the events of a model each call that writes it fires.
     */
    public function modelWrites(): ModelWrites
    {
        return new ModelWrites();
    }

    /**
     * Reads the observers of the models of a project and the event classes the models fire
     * for their own events.
     */
    public function modelEventsReader(): ModelEventsReader
    {
        $source = $this->classSource();

        return new ModelEventsReader($this->eloquent(), new ObserverRegistrations($source), new ModelEventClasses($source));
    }

    /**
     * Reads the listeners Laravel runs for the events of a project: those it registers, those
     * Laravel discovers, and the observers of its models.
     */
    public function projectEventsReader(): ProjectEventsReader
    {
        $source = $this->classSource();

        return new ProjectEventsReader(
            $source,
            $this->eventRegistrations(),
            $this->eventDiscoveryPaths(),
            new DiscoveredListeners($source),
            $this->modelEventsReader(),
        );
    }

    /**
     * Reads the listeners and the subscribers a class registers with the event dispatcher.
     */
    public function eventRegistrations(): EventRegistrations
    {
        return new EventRegistrations(new EventDispatcher($this->containerHelpers()));
    }

    /**
     * Builds the part of the graph the checks read: migrations, models and API resources,
     * from the source only. No check needs the routes, so checking never runs project code.
     */
    public function checkAnalyzer(): Analyzer
    {
        return new Analyzer($this->classIndexer(), [
            $this->migrationCollector(),
            $this->modelCollector(),
            $this->resourceCollector(),
        ], new PlainCodeReader($this->classSource(), $this->frameworkCalls(), $this->handlerMethods(), $this->classRoles(), $this->modelWrites(), $this->apiResources()));
    }

    /**
     * Reads and writes the baseline of the findings a project accepts.
     */
    public function baselineFile(): BaselineFile
    {
        return new BaselineFile(new JsonFile());
    }

    /**
     * Reads the settings a project keeps in `nexus.json`.
     */
    public function settingsFile(): SettingsFile
    {
        return new SettingsFile(new JsonFile());
    }

    /**
     * Runs every check `nexus check` makes on an analysis of the project.
     */
    public function checker(): Checker
    {
        $columns = new NullableColumns();
        $droppedColumns = new DroppedColumns();
        $missingColumnDoubts = new MissingColumnDoubts($this->eloquent(), $this->attributeHandling());
        $handling = $this->attributeHandling();

        return new Checker([
            new NullableColumnAccessorCheck($columns, $this->accessors(), $handling),
            new NullableColumnPropertyCheck($columns, new NullablePropertyTags($columns, $this->docProperties(), $this->accessors(), $this->casts(), $this->castTypes(), $handling), $this->resourceAttributes()),
            new DroppedColumnFillableCheck($droppedColumns, $this->fillable(), $this->mutators(), $this->casts(), $this->castTypes(), $handling),
            new DroppedColumnDefaultCheck($droppedColumns, $this->propertyAttributes(), $this->attributeDefaults(), $handling),
            new RenamedColumnCastCheck($droppedColumns, $this->casts(), $this->castTypes(), $this->accessors(), $handling, $this->eloquent(), $this->timestamps(), $this->softDeletes()),
            new MissingTimestampColumnCheck(new ModelTables(), $this->timestamps(), $missingColumnDoubts),
            new MissingSoftDeleteColumnCheck(new ModelTables(), $this->softDeletes(), $missingColumnDoubts),
            new MissingRelationKeyColumnCheck(new ModelTables(), $droppedColumns, $this->relationKeys(), $missingColumnDoubts, $this->queryColumns(), $this->accessors()),
            new DroppedColumnResourceCheck($droppedColumns, new ModelTables(), $this->resourceAttributes(), $this->accessors(), $this->casts(), $this->castTypes(), $handling),
        ]);
    }

    /**
     * Finds where code asks Laravel whether the user may do what it does.
     */
    public function authorizations(): Authorizations
    {
        return new Authorizations(new RequestLifecycle(), $this->classSource());
    }

    /**
     * Reads the aliases of the middleware of a project, as the router resolves them.
     */
    public function middlewareAliases(): MiddlewareAliases
    {
        return new MiddlewareAliases(new PhpFileParser(), $this->classSource());
    }

    /**
     * Reads the rules a project sets for its routes in its settings file.
     */
    public function rulesFile(): RulesFile
    {
        return new RulesFile(new JsonFile());
    }

    /**
     * Tells whether a model reads or writes its attributes the way Nexus mirrors Eloquent's.
     */
    public function attributeHandling(): AttributeHandling
    {
        return new AttributeHandling();
    }

    /**
     * Reads the properties a class declares in doc comments, as PHPStan resolves them.
     */
    public function docProperties(): DocProperties
    {
        return new DocProperties($this->classSource(), new DocCommentParser(), new DocNullability());
    }

    /**
     * Reads the casts of a model, as Eloquent builds them.
     */
    public function casts(): Casts
    {
        return new Casts($this->classSource(), new CastValues());
    }

    /**
     * Reads the values a config file sets by key, without running the file.
     */
    public function configFileReader(): ConfigFileReader
    {
        return new ConfigFileReader(new PhpFileParser());
    }

    /**
     * Reads which controller methods the statements of a route file route to, as the router
     * would register them, without running the file.
     */
    public function routeFileReader(): RouteFileReader
    {
        return new RouteFileReader(new PhpFileParser(), new RouteActions(), new ResourceRoutes());
    }

    /**
     * Tells which casts Eloquent reads NULL through as null.
     */
    public function castTypes(): CastTypes
    {
        return new CastTypes();
    }

    /**
     * Reads the cast getCasts() gives the key of a model.
     */
    public function keyCasts(): KeyCasts
    {
        return new KeyCasts($this->classSource(), $this->eloquent());
    }

    /**
     * Reads the database driver of the default connection of a project.
     */
    public function databaseDrivers(): DatabaseDrivers
    {
        return new DatabaseDrivers(new PhpFileParser());
    }

    /**
     * Tells the JSON an attribute of a model gives.
     */
    public function attributeJson(): AttributeJson
    {
        return new AttributeJson($this->accessors(), $this->typeJson(), $this->storedJson(), $this->modelRelations());
    }

    /**
     * Tells the JSON of what the table of a model stores, and the object its cast makes of it.
     */
    public function storedJson(): StoredJson
    {
        return new StoredJson($this->castJson(), $this->castTypes(), $this->columnJson());
    }

    /**
     * Reads the JSON every API resource of an analysis gives.
     */
    public function contractReader(): ContractReader
    {
        return new ContractReader($this->databaseDrivers(), $this->modelReader(), new ResourceJson($this->resourceFields(), $this->attributeJson(), new MemberJson($this->accessors(), $this->storedJson(), new DateMembers(), new EnumMembers(), $this->modelRelations(), $this->attributeJson()), new RelatedJson($this->modelRelations(), $this->attributeJson())));
    }

    /**
     * Compares the contract of a project with the one at a base revision.
     */
    public function contractComparisons(): ContractComparisons
    {
        return new ContractComparisons($this->contractReader(), new ContractComparer());
    }

    /**
     * Lends the files of a project at a base revision, which git reads into `.nexus/base`.
     */
    public function baseRevision(): BaseRevision
    {
        return new BaseRevision(new Git(new BoundedCommand(self::GIT_TIMEOUT_SECONDS)), new Directories());
    }

    /**
     * Reads the facts that decide the JSON of the attributes of a model.
     */
    public function modelReader(): ModelReader
    {
        return new ModelReader($this->eloquent(), $this->casts(), $this->keyCasts(), $this->timestamps(), $this->softDeletes(), new ModelTables(), $this->databaseDrivers());
    }

    /**
     * Tells the JSON a column gives an attribute without a cast, from each database driver.
     */
    public function columnJson(): ColumnJson
    {
        return new ColumnJson();
    }

    /**
     * Tells the JSON an attribute gives through its cast.
     */
    public function castJson(): CastJson
    {
        return new CastJson($this->castTypes(), new ClassJson());
    }

    /**
     * Tells the JSON of a value of a type a function declares.
     */
    public function typeJson(): TypeJson
    {
        return new TypeJson(new ClassJson());
    }

    /**
     * Tells the JSON of what an expression gives by its own form.
     */
    public function expressionJson(): ExpressionJson
    {
        return new ExpressionJson(new FunctionJson($this->typeJson()), new EnumMembers(), new StorageJson(), new DateJson(new DateMembers()));
    }

    /**
     * Finds the accessor Eloquent calls to read an attribute of a model.
     */
    public function accessors(): Accessors
    {
        return new Accessors(new Naming(), $this->classSource(), new EloquentAttribute());
    }

    /**
     * Reads the defaults a model gives in `defaults()` with HasDefaultAttributes.
     */
    public function attributeDefaults(): AttributeDefaults
    {
        return new AttributeDefaults($this->propertyAttributes(), $this->classSource());
    }

    /**
     * Reads the attributes a model lists in a property, such as `$fillable` or `$attributes`.
     */
    public function propertyAttributes(): PropertyAttributes
    {
        return new PropertyAttributes($this->classSource());
    }

    /**
     * Reads the timestamp columns a model sets when it is saved.
     */
    public function timestamps(): Timestamps
    {
        return new Timestamps($this->classSource());
    }

    /**
     * Reads the column a model that uses SoftDeletes filters every query on.
     */
    public function softDeletes(): SoftDeletes
    {
        return new SoftDeletes($this->classSource());
    }

    /**
     * Reads the attributes an API resource takes from what it wraps.
     */
    public function resourceAttributes(): ResourceAttributes
    {
        return new ResourceAttributes($this->classSource(), new VariableWrites());
    }

    /**
     * Reads the fields of the JSON an API resource gives.
     */
    public function resourceFields(): ResourceFields
    {
        return new ResourceFields(
            $this->classSource(),
            $this->returnedArrays(),
            new ResourceValues($this->resourceAttributes(), $this->classRoles(), $this->expressionJson(), new ResourceMethods($this->classSource(), $this->returnedArrays(), $this->typeJson(), $this->resourceAttributes())),
            $this->resourceAttributes(),
            $this->classRoles(),
        );
    }

    /**
     * Reads how a function builds the arrays it returns.
     */
    public function returnedArrays(): ReturnedArrays
    {
        return new ReturnedArrays(new VariableWrites());
    }

    /**
     * Reads the attributes a model lets fill() set.
     */
    public function fillable(): Fillable
    {
        return new Fillable($this->classSource(), $this->propertyAttributes());
    }

    /**
     * Finds the mutator Eloquent calls to set an attribute of a model.
     */
    public function mutators(): Mutators
    {
        return new Mutators(new Naming(), $this->classSource(), new EloquentAttribute());
    }

    /**
     * Reads which tests ran which code from the XML report that PHPUnit or Pest wrote with
     * --coverage-xml.
     */
    public function coverageReport(): CoverageReport
    {
        return new CoverageReport(new CoverageXml(), new TestFinder(new PestNames(new PhpFileParser())));
    }

    /**
     * Runs the project's tests, the one thing besides artisan that runs project code, to write
     * the coverage report `impact` reads.
     */
    public function testSuite(): TestSuite
    {
        return new TestSuite(new BoundedCommand(self::PHP_PROBE_TIMEOUT_SECONDS));
    }

    /**
     * Writes a coverage report into `.nexus/coverage` by running the project's tests, keeping
     * the last report until the run wrote a new one.
     */
    public function coverageRecorder(): CoverageRecorder
    {
        return new CoverageRecorder($this->testSuite(), new CoverageXml(), new Directories());
    }

    /**
     * Measures what the changes since a base revision, read from git, can affect in an analysed
     * project and, given a coverage report, which tests to run.
     */
    public function impactAnalyzer(): ImpactAnalyzer
    {
        return new ImpactAnalyzer(
            new GitChangeSource(new Git(new BoundedCommand(self::GIT_TIMEOUT_SECONDS)), new UnifiedDiff()),
            $this->changeLocator(),
            $this->propagator(),
            $this->coverageReport(),
            $this->testSelector(),
            $this->castedModelsReader(),
            $this->configReadersReader(),
            $this->viewsReader(),
            $this->componentsReader(),
            $this->viewCallsReader(),
        );
    }

    /**
     * Reads once the component classes of the project and the code Laravel runs of each as a
     * view renders it, for an impact run that changes code.
     */
    public function componentsReader(): ComponentsReader
    {
        return new ComponentsReader($this->handlerMethods());
    }

    /**
     * Reads once the methods of the project the views call and the code each may run, for an
     * impact run that changes code.
     */
    public function viewCallsReader(): ViewCallsReader
    {
        return new ViewCallsReader($this->viewSources(), $this->bladeCalls());
    }

    /**
     * Places the changes of a diff in the code, the routes, the config and the graph of the
     * project.
     */
    public function changeLocator(): ChangeLocator
    {
        return new ChangeLocator(new ShapeReader(new PhpFileParser()), new Registrations($this->classSource()), [
            new RouteFileChanges($this->routeFileReader()),
            new ConfigFileChanges($this->configFileReader()),
            new ViewFileChanges(new ViewNames(), $this->viewText()),
        ]);
    }

    /**
     * Picks the tests to run for a change from a coverage report of a run before it.
     */
    public function testSelector(): TestSelector
    {
        return new TestSelector($this->propagator(), new PhpFileParser(), new TestFileClasses(new PhpFileParser()));
    }

    /**
     * Reads once which methods of the project read which config keys, for an impact run that
     * follows a changed config value to them.
     */
    public function configReadersReader(): ConfigReadersReader
    {
        return new ConfigReadersReader($this->classSource(), $this->configReads());
    }

    /**
     * Reads once the views of the project and the methods that render them, for an impact run
     * that follows a changed view to them.
     */
    public function viewsReader(): ViewsReader
    {
        return new ViewsReader(
            new ViewRenderersReader($this->classSource(), $this->viewRenders(), new ComponentTemplates()),
            new BladeViewsReader(
                $this->viewSources(),
                $this->bladeReferences(),
                $this->bladeComponents(),
                new AnonymousComponentPathsReader($this->classSource(), new AnonymousComponentPaths($this->pathExpressions()), new ViewNames()),
                $this->livewireComponents(),
            ),
        );
    }

    /**
     * Reads the source of each view of a project.
     */
    public function viewSources(): ViewSources
    {
        return new ViewSources(new PhpFiles(), new ViewNames());
    }

    /**
     * Finds the config keys code reads.
     */
    public function configReads(): ConfigReads
    {
        return new ConfigReads(new StringStart());
    }

    /**
     * Finds the views code renders.
     */
    public function viewRenders(): ViewRenders
    {
        return new ViewRenders(new StringStart(), new ViewNames());
    }

    /**
     * Reads what a Blade view refers to: views, components and Livewire components.
     */
    public function bladeReferences(): BladeReferences
    {
        return new BladeReferences(new BladeDirectives(), new PhpFileParser(), $this->viewRenders(), new BladeSource());
    }

    /**
     * Reads the methods the PHP of a Blade view calls.
     */
    public function bladeCalls(): BladeCalls
    {
        return new BladeCalls(new BladeSource(), new BladeDirectives());
    }

    /**
     * Finds what a Blade component tag stands for: a component class or an anonymous view.
     */
    public function bladeComponents(): BladeComponents
    {
        return new BladeComponents(new Naming(), new ViewNames());
    }

    /**
     * Finds the class of a Livewire component by its name.
     */
    public function livewireComponents(): LivewireComponents
    {
        return new LivewireComponents(new Naming());
    }

    /**
     * Reads the casts of every model once for an impact run, which follows a change in an enum
     * or a cast class to the models that cast to it.
     */
    public function castedModelsReader(): CastedModelsReader
    {
        return new CastedModelsReader($this->casts(), $this->castTypes());
    }

    /**
     * Follows the changes through the graph to the routes, actions, models, tables and
     * migrations they can affect.
     */
    public function propagator(): Propagator
    {
        return new Propagator(new RequestLifecycle());
    }

    /**
     * Indexes the classes, traits, interfaces and enums under the project's composer autoload
     * directories, which every collector then reads.
     */
    public function classIndexer(): ClassIndexer
    {
        return new ClassIndexer(new PhpFileParser(), new PhpFiles());
    }

    /**
     * Replays the project's migrations, without running them, into tables, columns and foreign
     * keys.
     */
    public function migrationCollector(): MigrationCollector
    {
        return new MigrationCollector(
            new MigrationFinder(),
            new MigrationParser(new PhpFileParser(), new SchemaCallFinder(new Unroller(new VariableWrites()), new RawSql()), $this->blueprintParser(), new RawSql()),
        );
    }

    /**
     * Finds the Eloquent models of the project and the table each one maps to.
     */
    public function modelCollector(): ModelCollector
    {
        return new ModelCollector($this->eloquent());
    }

    /**
     * Reads the routes from `artisan route:list --json`: the one collector that boots the
     * application, so it is skipped when reading the source only. A route to a Livewire
     * component runs the methods Livewire runs of a page.
     */
    public function routeCollector(): RouteCollector
    {
        return new RouteCollector(new ArtisanRouteSource(new Artisan(new BoundedCommand($this->artisanTimeoutSeconds))), $this->handlerMethods());
    }

    /**
     * Knows which classes are API resources, which resource a model picks and whether a
     * resource wraps what it is created with.
     */
    public function apiResources(): ApiResources
    {
        return new ApiResources($this->classSource(), $this->classRoles());
    }

    /**
     * Knows Eloquent's conventions: which classes are models and the table of each.
     */
    public function eloquent(): Eloquent
    {
        return new Eloquent(new Naming());
    }

    /**
     * Tells the model whose instances an expression holds, from the query that gives them, and
     * the model of the one instance a query finds.
     */
    public function queryResults(): QueryResults
    {
        return new QueryResults($this->eloquent(), $this->modelRelations());
    }

    /**
     * Reads the relations of models from the code of their methods.
     */
    public function modelRelations(): ModelRelations
    {
        return new ModelRelations($this->eloquent());
    }

    /**
     * Reads the keys Eloquent joins the relations of a model by.
     */
    public function relationKeys(): RelationKeys
    {
        return new RelationKeys($this->eloquent(), new Naming());
    }

    /**
     * Tells whether a model its query loads may have the columns of other tables.
     */
    public function queryColumns(): QueryColumns
    {
        return new QueryColumns();
    }

    /**
     * Finds the PHP files of the project whose code may create an API resource.
     */
    public function codeFiles(): CodeFiles
    {
        return new CodeFiles();
    }

    /**
     * Finds the API resources of the project and the models each one wraps.
     */
    public function resourceCollector(): ResourceCollector
    {
        return new ResourceCollector(
            $this->apiResources(),
            new DocMixins($this->classSource(), new DocCommentParser()),
            new ResourceCreations($this->queryResults()),
            $this->codeFiles(),
            new PhpFileParser(),
            $this->handlerMethods(),
        );
    }

    /**
     * Links each controller action to the models its code uses.
     */
    public function actionCollector(): ActionCollector
    {
        return new ActionCollector(new ModelUses(new RowWrites()), $this->authorizations());
    }

    /**
     * Adds the jobs of a project, each linked to the models its code uses.
     */
    public function jobCollector(): JobCollector
    {
        return new JobCollector($this->classRoles(), $this->handlerMethods(), new ModelUses(new RowWrites()));
    }

    /**
     * Adds the listeners of the events of a project, each linked to the models its code uses.
     */
    public function listenerCollector(): ListenerCollector
    {
        return new ListenerCollector($this->handlerMethods(), new ModelUses(new RowWrites()));
    }

    /**
     * Turns the Blueprint calls of a migration's schema callback into table operations. A
     * method that none of the registered families handles, such as a macro, becomes a notice.
     */
    public function blueprintParser(): BlueprintParser
    {
        $naming = new Naming();
        $eloquent = new Eloquent($naming);
        $foreignKeys = new ForeignKeyDefinition($naming);
        $columns = new ColumnDefinition($foreignKeys);

        return new BlueprintParser(new Unroller(new VariableWrites()), [
            new IdMethod($columns),
            new ColumnTypeMethod($columns),
            new AddColumnMethod($columns),
            new MorphsMethod(),
            new TimestampsMethod(),
            new SoftDeletesMethod(),
            new RememberTokenMethod(),
            new ForeignIdForMethod($columns, $eloquent),
            new ForeignMethod($foreignKeys),
            new RenameColumnMethod(),
            new DropColumnMethod(),
            new DropShortcutMethod(),
            new DropForeignMethod($naming),
            new DropForeignIdForMethod($eloquent, $naming),
            new TableCommandMethod(),
            new IgnoredMethod(),
        ]);
    }
}
