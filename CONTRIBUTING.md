# Contributing to Nexus for Laravel

This guide is the style and the quality bar of the code. How to set the project up and run
its checks is in the [README](README.md#development).

Laravel developers judge an analyzer by its own source: if that is messy, nobody trusts what
it says about theirs. These rules keep the code uniform.

Before finishing any change, run `composer check` (Pint, PHPStan, Pest). All three must pass.

## Toolchain (source of truth)

- PHP `^8.4`: the tool must run on PHP 8.4, 8.5 and 8.6. CI runs the full suite on all three.
  Write for 8.4 and use what it offers: typed class constants, `#[\Override]` on every method
  that implements or overrides one (PHPStan enforces it), `new Foo()->bar()` without extra
  parentheses, `array_find()` / `array_any()` / `array_all()`. Do not use anything newer
  than 8.4 (the pipe operator `|>`, `clone with`, `array_first()`, `#[\NoDiscard]`):
  PHPStan checks the whole 8.4–8.6 range through `phpVersion`.
- The analyzed project may need a different PHP than the one running Nexus. Code that runs
  the project (artisan) must never assume they are the same.
- Formatting: Laravel Pint with `pint.json` (PER Coding Style 2.0 + strict rules). Never
  format by hand against Pint; if a rule is wrong, change `pint.json`.
- Static analysis: PHPStan level `max` + strict rules, no baseline, no `@phpstan-ignore`
  without a one-line reason next to it.
- Tests: Pest.

## Architecture

```
benchmark/src/  the backtests (Nexus\Benchmark): replay project history against an oracle
                written apart from Nexus, and against the project's own tests; they have
                their own composition root and use any layer
src/
  Console/      application, commands and reports; the only layer that writes output
  Services.php  composition root: the only place that creates services and connects them
  Impact/       what a git diff changed, placed in methods, classes and graph nodes, and
                followed through the graph to what it can affect (Diff/ reads unified
                diffs; ChangeSource is the outside-world boundary; ChangeLocator compares
                each file with its rebuilt earlier version through Php\ShapeReader;
                ChangeScope decides how far a code change reaches)
  Check/        rules the project must keep: a Check per rule (Contract/ for models and API
                resources against the schema), run by Checker on an analysis; each Finding
                points at the line to fix and the line that makes it a problem, and what a
                check cannot tell is a Diagnostics\Doubt it notes instead
  Api/          the JSON contracts of the API resources: the JSON each attribute of a
                model gives (AttributeJson, from the ModelFacts ModelReader reads once a
                model) and each resource (ResourceJson), as a TypedValue with each Doubt
                of what Nexus cannot tell, read for every resource into an ApiContract
                (ContractReader); the changes from the contract of a base
                (ContractComparer, with JsonFits telling how JSON fits) into a
                ContractComparison
  Coverage/     which tests ran which code, read from the XML report `phpunit --coverage-xml`
                writes (CoverageXml streams it; Pest mirrors Pest's test names; ReportRoot
                finds a CI runner's source directory in the project)
  Discovery/    one directory per collector area: Migration/, Model/, Route/, Action/, Job/,
                Listener/, Resource/; at its root, what several areas share about collecting
                (ModelUses, the uses edges of actions, jobs and listeners)
  Analysis/     Analyzer, AnalysisContext, AnalysisResult, the Collector contract
  Index/        the Index contract and its SQLite implementation
  Laravel/      framework rules mirrored exactly: naming, pluralization, Eloquent, what a
                model or an API resource does with its attributes, the service container,
                the events, their listeners and the observers of models, and the methods
                Laravel runs for a job, a mail, a notification or a write of a model, all
                read from the source
  Php/          PHP parsing, AST helpers, the class index, the methods a method reaches
                (CallGraph over compact MethodCode facts), and values known from the source
                (KnownValues, Unroller) that collectors read instead of running the code
  Project/      the analyzed Laravel application: paths, composer data, artisan, git
  Diagnostics/  Diagnostic, Diagnostics, DiagnosticScope, Severity, and Doubt: why Nexus
                cannot tell, at the line that makes it so
  Graph/        Node, Edge, NodeId, kinds, confidence, Graph; depends on nothing
```

The list is also the layer order, from top to bottom. A module may use the modules below
it and never the ones above it; `tests/Architecture` fails the build on a violation.
Collector areas (`Discovery/Migration`, `Discovery/Model`, `Discovery/Route`,
`Discovery/Action`, `Discovery/Job`, `Discovery/Listener`, `Discovery/Resource`) never use
each other; a collector that connects the nodes of other areas reads them from the graph.
What two areas share belongs in a lower layer (`Laravel\Eloquent` is used by both the model
collector and `foreignIdFor()`), or, when it is about collecting itself, at the root of
`Discovery`, which uses no area (`Discovery\ModelUses` adds the `uses` edges of actions, jobs
and listeners).

- When code mirrors a Laravel convention, mirror the framework's real algorithm and keep
  it in `Laravel/`, so a wrong guess has exactly one place to be fixed.
- A collector reads the project and writes nodes and edges into the graph. It never prints,
  never exits and never throws for a single bad file: it records a diagnostic and goes on.
  It throws `CollectorFailed` only when the whole area cannot be collected (for example,
  artisan does not boot); the analyzer turns that into a warning.
- Wiring lives in `Nexus\Services` (and commands with their reports in
  `Console\Application`). No service locator, no static mutable state, no globals, no
  singletons. Tests build services through `Services` too, so they run the real wiring.
- The analyzer never changes the analyzed project. The only thing it may write there is
  the `.nexus/` directory. Project code runs only through explicit artisan commands in a
  subprocess.
- Output must be deterministic: sort nodes, edges and diagnostics before rendering or
  storing. The same project must give the same graph and the same JSON report byte for
  byte; timings appear only in the human text report.

## Principles

Every change is checked against these. When two pull in different directions, prefer the
simpler code and say why in the commit body.

**SOLID, as applied here**

- **Single responsibility.** A class has one reason to change. Finding files
  (`MigrationFinder`), reading PHP (`SchemaCallFinder`, `BlueprintParser`), mirroring
  Laravel (`Eloquent`, `Naming`), replaying state (`DatabaseSchema`), filling the graph
  (collectors) and printing (`Report`) are separate classes. Split a class when its
  description needs "and", when its methods use disjoint fields, or when its test needs
  unrelated setup.
- **Open/closed.** New Laravel vocabulary is a new class, not an edit to a switch: a
  Blueprint method family is a `BlueprintMethod`, an area is a `Collector`, an output
  format is a `Report`, each registered in `Services` or `Console\Application`. A `match`
  over a closed set (an enum, the cases of one small family) is fine; a `match` over
  strings that grows with every Laravel release is not.
- **Liskov substitution.** Implementations honor their contract completely: same return
  shape, same failure behavior (a collector reports a bad file as a diagnostic and never
  throws for it), no stricter input. Never implement a method by throwing "not supported".
- **Interface segregation.** Interfaces are small and named after a role: `Collector`,
  `RouteSource`, `Index`, `Report`, `BlueprintMethod`. Pass the narrowest thing a class
  needs: a parser gets a `DiagnosticScope`, not the whole `AnalysisContext`.
- **Dependency inversion.** Policy depends on abstractions it owns; details implement them.
  Everything that touches the outside world (processes, storage, the terminal) sits behind
  an interface, so the code above it is tested with real fixtures or simple fakes.
  Collaborators arrive through the constructor; only `Services` and `Console\Application`
  call `new` on services.

**And the rest**

- **Acyclic dependencies.** Layers as listed above, enforced by arch tests.
- **DRY for knowledge, not for text.** Each rule has one home: a Laravel convention in
  `Laravel/`, a diagnostic source in its collector's `name()`, wiring in `Services`. Two
  similar lines that encode different rules stay separate.
- **KISS and YAGNI.** Build what a test or a real project needs now. An interface needs a
  reason: an outside-world boundary, a second implementation, or a vocabulary that grows.
  No speculative options, flags or extension points.
- **Composition over inheritance.** Classes are final; share behavior through small
  collaborators (`ColumnDefinition`, `ForeignKeyDefinition`). The only inheritance is
  framework extension points (Symfony `Command`, `Application`) and `NexusException`.
- **Tell, don't ask.** Ask the object that owns the data to do the work
  (`$schema->rename($from, $to)` also moves the foreign keys) instead of pulling its data
  out and changing it elsewhere.
- **Immutable by default.** Value objects are `final readonly` and change through
  `with...()` methods. Mutable objects are builders that stay inside one job: `Graph`,
  `DatabaseSchema`, `Table`, `Diagnostics`.
- **Fail soft, never silent.** Anything Nexus cannot read becomes a diagnostic with a
  location. A construct that is skipped without a diagnostic is a bug.

## Classes

- Every file starts with `declare(strict_types=1);`. One class, interface or enum per file.
- Class constants always have a type: `private const array OPERATIONS = [...]`.
- Classes are `final` by default. Value objects and stateless services are `final readonly`.
  Use inheritance only for a real "is a" relation with a framework type (Symfony `Command`,
  exceptions). Reuse code by composition.
- Constructor property promotion. Named constructors for value objects with more than one
  way to build them (`NodeId::table('users')`, `InvalidProject::missingArtisan($path)`).
- Closed sets are string-backed enums (`NodeKind`, `EdgeKind`, `Confidence`, `Severity`).
  No string constants for kinds, no magic strings compared in several places.
- Data crossing a module boundary is a value object, not an array. Arrays are fine inside
  a method or for `list<...>` of value objects.
- Public API first, then private helpers, in call order. Keep classes small; when a class
  needs a section comment, it is two classes.

## Methods

- Native types on every parameter, return and property. `mixed` only at a boundary
  (`json_decode`, process output, AST literal values), narrowed on the next lines.
- Small methods at one level of abstraction. Early returns, no `else` after `return`,
  nesting depth of two at most inside a method.
- Name methods by what they return or do: `tableName()`, `collect()`, `isModel()`.
  Boolean methods read as questions: `isAbstract()`, `hasColumn()`.
- Strict comparisons only. No `empty()`, no `@` error suppression, no `compact`/`extract`.
- Prefer `array_map` / `array_filter` / `foreach` with clear names over clever one-liners.

## Errors

- Each module has exceptions named after the problem, with named constructors, extending
  `Nexus\NexusException`: `InvalidProject::notLaravel($path)`, `CollectorFailed::because(...)`.
- Never catch `\Throwable` or `\Exception` broadly to hide a problem. Catch the specific
  exception, then either turn it into a diagnostic with a source location or rethrow.

## Comments and PHPDoc

Every class, interface, enum and trait has a docblock, and so does every public method,
constructors included. The docblock says something in words: a summary, or a description
after a tag's type. `tests/Architecture/DocumentationTest.php` enforces both.

- A class docblock says in a sentence or two what the class is for and, when it matters,
  why it exists or which Laravel or PHP behavior it mirrors, such as
  ``/** `$table->morphs('commentable')` adds commentable_type and commentable_id. */``.
- A method docblock says what the method does or what its result means in the words of the
  domain, what a parameter means when its name does not say it, and `@throws` for an
  exception callers must handle. It explains; it never repeats the signature: on
  `name(): string`, "Returns the name" says nothing, "the table name as the migration
  writes it" does.
- PHPDoc types for what native types cannot say: `@param list<Node> $nodes`,
  `@return array<string, Column>`, array shapes. A description may follow the type, as in
  `@return list<string> parent first, ending with the first ancestor outside the project`.
- Inside a method, a one-line "why" above code that is not obvious (a Laravel quirk the code
  mirrors, a parser edge case), with a link when there is one. Private methods and
  properties get a docblock when it helps the reader; it is not required.
- English sentences in the present tense. Start with the verb or the thing ("Reads the
  migrations...", "The tables a model maps to..."), not "This method" or "This class".
- Forbidden: comments restating code, section banners, commented-out code, TODO/FIXME
  (open an issue instead).

## Naming (one concept, one word)

| Concept | Word in code | Never |
|---|---|---|
| The Laravel application being analyzed | `project` | app, repo, codebase, target |
| Controller method or closure a route points to | `action` | handler, endpoint |
| A thing in the graph | `node` | vertex, entity, item |
| A relation in the graph | `edge` | link, relation, connection |
| Code that fills the graph for one area | `collector` | scanner, extractor, provider |
| A problem found while analyzing | `diagnostic` | error, issue, message |
| A place where the project breaks a rule a check enforces | `finding` | issue, violation, error |
| Where something is in the source | `SourceLocation` (`file`, `line`) | position, place |

- No abbreviations except standard ones: `id`, `uri`, `sql`, `json`, `php`, `ast`.
- File paths stored in nodes and diagnostics are relative to the project root, with `/`.

## Tests

- Every collector has unit tests against fixtures in `tests/Fixtures/`. Fixtures look like
  real Laravel code, because that is what the collector meets in the wild.
- Every command has a feature test through Symfony `CommandTester`.
- Test names describe behavior: `it('infers the table name of a pivot model in singular form')`.
- Fakes over mocks. Do not mock value objects or the graph.
- A bug fix starts with a failing test that reproduces it, usually a new case in a fixture.
- `tests/Conformance` proves the replayed schema against a real database: it runs the
  migrations of `tests/Fixtures/shop` on SQLite through `illuminate/database` and compares
  tables, column types, nullability and foreign keys. Every schema construct Nexus supports
  appears in a runnable shop migration; the `blog` fixture keeps the cases that cannot run
  (macros, broken files, unreadable names). It also loads every model of
  `tests/Datasets/Accessors.php` into Eloquent, which must call the accessor Nexus finds and
  throw on null exactly where Nexus says, and every model of `tests/Datasets/Casts.php`, whose
  getCasts() must match the casts Nexus reads, and reads NULL through every cast of
  `tests/Datasets/CastTypes.php` and every cast class of the installed Eloquent, which must
  give null exactly where Nexus says. Every model of `tests/Datasets/Mutators.php` must have a
  mutator exactly where Nexus finds one, and every model of `tests/Datasets/Fillable.php` the
  getFillable() Nexus reads, and every model of `tests/Datasets/AttributeDefaults.php` must
  start with the defaults Nexus reads. A model saved with a dropped column's attribute or
  default must fail on that column exactly where `dropped-column-fillable` or
  `dropped-column-default` reports, and a model loaded from the database must read a renamed
  column uncast exactly where `renamed-column-cast` reports. Every model of
  `tests/Datasets/Timestamps.php` must set the timestamp columns Nexus reads, and saving a
  model must fail on a timestamp column exactly where `missing-timestamp-column` reports;
  the same holds for `tests/Datasets/SoftDeletes.php`, queries and `missing-soft-delete-column`.
  Every resource of `tests/Datasets/ResourceAttributes.php` must ask what it wraps for the
  attributes Nexus reads, and a resource turned into an array must find an attribute
  missing exactly where `dropped-column-resource` reports, and read null through a resource
  exactly where `nullable-column-property` reports a tag of the resource. Every resource of
  `tests/Datasets/ResourceFields.php`, resolved through the installed `JsonResource` around a
  bare post and a post with every attribute and relation, must give each field Nexus says
  it always gives, lack each field Nexus says is optional at least once, give no field Nexus
  does not name, and give each scalar a type Nexus tells. Every cast of
  `tests/Datasets/CastJson.php`, read from a column through Eloquent and written with
  `json_encode()`, must give JSON of the type Nexus tells, and the dataset must hold every
  primitive cast type and cast class of the installed Eloquent. Every column type of
  `tests/Datasets/ColumnJson.php`, written into a real database of each driver and read back
  through Eloquent, must give JSON of the type Nexus tells for that driver. Every declared
  type of `tests/Datasets/TypeJson.php` must give JSON of the type Nexus tells when PHP
  writes a value a method declaring it returns. Every model of `tests/Datasets/KeyCasts.php`
  must give its key the cast in getCasts() Nexus reads; where Nexus doubts it, that cast or
  none. Every model of `tests/Datasets/ModelConnections.php` must name the connection in
  getConnectionName() Nexus reads, where Nexus does not doubt it. Every attribute of
  `tests/Datasets/AttributeJson.php`, read from rows of real tables through Eloquent and
  written with `json_encode()`, must give JSON of the type Nexus tells, and the resources of
  `tests/Datasets/ResourceJson.php`, resolved around those rows, JSON of the contract Nexus
  reads, each nested resource JSON of its own; validated with `opis/json-schema`, they must
  also be JSON the OpenAPI document of `contract` allows, and compiled with `tsc --strict`,
  JSON of the types of its TypeScript (`NEXUS_TEST_TSC`). Every pair of
  `tests/Datasets/JsonFits.php` must fit as JsonFits says: where it says the JSON fits, the
  contract before must take every sample of the JSON after; where it breaks, it must refuse one.
  Every relation of `tests/Datasets/RelationKeys.php`, made by the installed Eloquent, must
  give the keys Nexus reads, and name the key its query names in the table of the related
  model; a relation of a post must find nothing, or its query fail, exactly where
  `missing-relation-key-column` reports. Every call of `tests/Datasets/RowWrites.php`, made on
  a real database, must write rows exactly where RowWrites says it does. Write the
  conformance test of a check before its documentation: it decides whether the claim of the
  check is true at all. A conformance failure is a bug in Nexus, never a reason to loosen the
  comparison.
- `tests/Architecture` holds the rules that keep the design honest: layers, final classes,
  strict types, named exceptions, no debug calls, docblocks. Add a rule there instead of a reminder here
  whenever a rule can be checked by a machine.
- Before a release, run the static collectors on large open-source Laravel applications
  (only reading their source, never running their code) and read every diagnostic: each one
  is either a real limitation to document or a bug to fix.

## Reference example

```php
<?php

declare(strict_types=1);

namespace Nexus\Graph;

/**
 * A relation between two nodes of the graph, with how sure Nexus is of it and the line of
 * code that states it.
 */
final readonly class Edge
{
    /**
     * @param SourceLocation|null $evidence the line that states the relation, when one does
     */
    public function __construct(
        public NodeId $source,
        public NodeId $target,
        public EdgeKind $kind,
        public Confidence $confidence,
        public ?SourceLocation $evidence = null,
    ) {}

    /**
     * Identifies the edge within a graph, which holds one edge per source, kind and target.
     */
    public function key(): string
    {
        return "{$this->source}|{$this->kind->value}|{$this->target}";
    }
}
```

What this shows: `final readonly`, promoted typed properties, enums instead of strings,
an optional evidence location, a tiny method named by what it returns, and docblocks that
say what the class and the method mean instead of repeating their types.

## Documentation

- `README.md` describes what Nexus does today, exactly. When a change alters anything a user
  can see (commands, options, output, graph kinds, attributes, limitations, requirements),
  update the README in the same commit. Never document a feature before it works; planned
  work belongs in the Roadmap section only.
- `CHANGELOG.md` gets a line under `[Unreleased]` in the same commit as every change a
  user can see, in the words of a user: what they can do now, not which class changed.

## Commits and pull requests

- Subject: `<area>: <what changed, imperative, lowercase>`, under 60 characters, no period.
  Areas: `analysis`, `discovery`, `graph`, `index`, `console`, `php`, `project`, `laravel`,
  `diagnostics`, `impact`, `check`, `api`, `coverage`, `benchmark`, `tests`, `ci`, `deps`,
  `docs`.
  Example: `discovery: replay schema changes from migrations`.
- Body only when the subject cannot carry the why: 1–4 plain sentences.
- One logical change per commit. No emoji, no `feat:`/`fix:` prefixes, no trailers.
