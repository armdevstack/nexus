# Changelog

All notable changes to Nexus for Laravel are recorded here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and versions follow
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.1.2] - 2026-12-26

### Fixed

- The GitHub Actions run in other repositories: `armdevstack/nexus`, its `check` and its
  `contract` were left out of the archive GitHub downloads, so a workflow that used one
  failed with `Can't find 'action.yml'`. The archive holds `composer.lock` too, so an action
  installs the versions Nexus is tested with.
- Errors and warnings show `<` as it is, where they put a backslash before it, as in the
  advice of `nexus coverage` to name the code to cover in a `<source>` element.

## [0.1.1] - 2026-12-26

### Fixed

- The errors `nexus mcp` gives a coding agent name its tools and arguments, such as
  `nexus_graph_find`, where they named options of the command line, such as `--find`.

## [0.1.0] - 2026-12-26

### Added

- `nexus analyze` builds a graph of a Laravel project and writes it to a SQLite index at
  `.nexus/index.sqlite`: routes, controller actions, Eloquent models, tables, columns,
  foreign keys and migrations, each with the file and line it comes from and a confidence.
- Migrations are replayed in order into the final database schema, renames and drops
  included; a conformance test checks the replay against a real database. The graph keeps
  the columns migrations dropped or renamed, with the line that did it, and marks the tables
  a migration changes in a way Nexus could not read, raw SQL included.
- API resources in the graph, JSON:API resources included, each linked to the models it
  wraps: from `#[UseResource]`, a `@mixin` tag, Laravel's naming rule, and the places that
  create it from a query of a model or of a relation of one, a relation read as a property,
  a variable that holds one or a parameter declared with one, `toResource()` and
  `toResourceCollection()` given the resource among them. The `analyze` summary counts them
  (`resources`, `resource_models` in JSON), and a resource tied to no model is a notice that
  says why.
- Each controller action is linked to the models its code uses, through its helper methods,
  its traits and the services, repositories, enums and models it calls, those it asks the
  service container for with `app()`, `resolve()` or `App::make()`, by a class or a name the
  project binds, also in a `foreach` over a known array (`foreach ($this->repositories as
  $interface => $class)`), those a variable holds once a typed property is assigned to it
  (`$posts = $this->posts`), those an inline `@var` tag states a variable holds, as PHPStan
  reads the tag, those its facades and real-time facades stand for, those the methods of the
  project return, as their declared return types name them, and the methods Laravel runs for
  the jobs, mails, notifications and events it dispatches, sends or notifies, and the JSON
  resources it creates, included: the listeners of an event are those the project registers
  and those Laravel discovers, and a resource runs what Laravel runs as it sends it, its
  `toArray()` among them, also for each item of a collection of resources, for a resource
  created inside another, and for the resource a model, or a collection of models, is turned
  into by `toResource()` or `toResourceCollection()`, as Laravel picks it. An object created
  with `new` or by a static call of its class is that very class, and so is the model a
  relation of one model loads, read as a property (`$comment->post->publish()`); a declared
  type is each class the service container may build for it.
- Jobs and the listeners of events in the graph, each linked to the models its code uses as
  an action is and placed at its class or its method: a job is a class the queue runs or the
  bus dispatches, through `ShouldQueue` or the `Dispatchable` and `Queueable` traits, a
  listener a method Laravel runs when an event fires. Listeners are matched as the
  dispatcher matches them: by the name of the event as registered, by wildcard and by
  interface; a listener named by an interface is each class the container may build for it;
  a discovered class counts only when Laravel would build it, would take its file to declare
  it and its `shouldBeDiscovered()` agrees. The notifications that extend `ResetPassword` or
  `VerifyEmail` run the methods their `toMail()` calls. The `analyze` summary counts jobs
  and listeners (`jobs`, `listeners` in JSON), and the `impact` reports show them when the
  project has any.
- Model events: a model the code writes, with `save()`, `update()`, `delete()`,
  `Post::create()` or another method that fires Eloquent's events, also on a query of the
  model or a relation that gives it (`Post::where(...)->firstOrCreate()`,
  `$post->comments()->create()`), runs the class its `$dispatchesEvents` maps each event to
  and the listeners of `eloquent.{event}: {model}`: the closures the boot methods of the
  model and of its traits register for the event (`static::saving(fn ($post) => ...)` in
  `booted()`), and its observers, read from `#[ObservedBy]` on the model and its parents and
  from `observe()`. Each method of an observer is a listener in the graph, so `impact` shows
  it and follows a change in it to the actions that write the model. The one model a query
  finds (`Post::findOrFail($id)`), called on at once or through a variable, counts as that
  model, and so does the one model a relation of one model gives (`$comment->post`,
  `$post->comments()->first()`), a relation being a method of the model that returns
  `$this->hasMany(Comment::class)` or another relation method of Eloquent.
- `nexus impact --base=<revision>` places the lines changed since the base in the methods
  and bodies of classes, traits, interfaces and enums, and in migrations, leaves out changes
  to comments, layout and imports, and follows the rest to the actions, routes, jobs,
  listeners, API resources, models and tables they can affect, a job, a listener or a
  resource through the methods Laravel calls on it (a resource's `toArray()` first), a
  resource through the models it wraps too, a model through the enums and cast classes its
  casts name too, read once per run; a model whose casts Nexus cannot all read is noted and
  taken to cast to any of them. A change in a route file is placed on the actions whose
  routes it adds, removes or changes, read from the file without running it, when the change
  is all in routes to controller methods that the routes of the project list. A change in a
  config file is placed on the values it changes, by key, and follows them to the actions
  whose code reads them through `config()`, the `Config` facade or the config repository,
  and to the jobs, listeners and resources whose code does. A change in a view is followed
  to the actions, jobs, listeners and resources that render it, itself or through the
  layouts, includes, Blade components and Livewire components that render it in turn,
  anonymous components in the directories `Blade::anonymousComponentPath()` registers and
  the classes `@component` names among them, and the views the PHP of its `@php` blocks and
  echoes renders, while a component chosen at runtime counts as rendering any view; a change
  only to its Blade comments, or to the whitespace of its HTML that a browser shows the
  same, counts as cosmetic. A change in the class of a Blade component, in a public method
  the template may call, in its `render()` or constructor, or in code they run, and a change
  in any method of a Livewire component, whose template runs in the scope of the component,
  is followed to the actions, jobs, listeners and resources that render a view that uses the
  component. A route to a Livewire component, which Livewire shows as a whole page, is an
  action that runs those methods of the component, so a change in them, or in what they
  reach, reaches the route, and its tests are those that ran the component's `render()`. A
  change in a method of the project the PHP of a view calls, in its echoes, `@php` blocks,
  directive arguments and bound attributes (`{{ $post->url() }}`, `:href="$post->url()"`),
  or in code it runs, is followed the same way to the actions, jobs, listeners and resources
  that render the view: a call on an object counts in each class and enum of the project
  with a public method of the name, but for the names of the methods of Laravel's
  collections, and a call on what Laravel gives every view or on one of its own objects a
  helper returns is left out. A change to what the project registers with Laravel, in a
  service provider, the accessor of a facade, the `subscribe()` of a subscriber or the
  attributes of the service container, is listed as not traced.
- `nexus impact --of=<change>` measures a change not made yet in place of `--base`: a method
  (`Class::method`), a class, or a node of the graph by its id or its name, a column
  standing for its table. It is followed as a change of a diff is, with the tests to run;
  the reports say that the changes are named, and the JSON report has a null `base`.
- `nexus impact --coverage=<dir>` reads a PHPUnit XML coverage report and lists the tests to
  run for the change, the changed code no test runs, and the files the report does not
  cover; a changed route selects the tests that ran its action, a changed config value the
  tests that ran a method that reads it, a changed view the tests that ran a method that
  renders it, and a change that reaches a job, a listener or a resource the tests that ran
  it. It gives the `php artisan test` command that runs those tests and not the rest of
  their files: their files with a `--filter` that PHPUnit and Pest both take, which matches
  each test by name, every data set included, and every test of a changed test file the
  report lists no test of; the JSON report has the filter as `filter`.
- `nexus coverage` runs the project's tests with PCOV or Xdebug and keeps their XML coverage
  report in `.nexus/coverage`, replacing the last report only once the new one is whole.
  `nexus impact` reads that report when no `--coverage` is given.
- `nexus impact --format=markdown` writes the impact as GitHub Markdown for a pull request
  comment, with every name from the project written as code.
- A GitHub Action that posts the impact of a pull request as a comment, updated on every
  push, and writes it to the job summary. It updates only a comment its own token posted.
- `nexus check`, which finds accessors that cannot take the null their column allows,
  `@property` types of models and API resources that declare such a column never null,
  fillable attributes and defaults (`$attributes` and `defaults()`) whose column a migration
  dropped or renamed, casts left on the old name of a renamed column, timestamp and soft
  delete columns a model needs that its table does not have, the keys of `belongsTo()`,
  `hasOne()` and `hasMany()` relations a table does not have, and API resources that read a
  dropped or renamed column of their model, also through a variable set to
  `$this->resource`, reading the source only. It lists the columns it could not check, with
  the check and the reason, and what the analysis could not read; its summary counts the
  models and API resources it read; each finding names its subject, the column and the code
  without lines; and it stays bounded on hostile doc comments, constants and code.
- A baseline of accepted findings for `check`: `--generate-baseline` writes every finding
  to `nexus-baseline.json` in the project (or the file `--baseline` names), and later runs
  report and fail only on the findings it does not accept. A finding is known by its check,
  file and subject, never its line, so it stays accepted when the code moves; accepted
  findings no longer found are listed as resolved, without failing the run; a baseline
  Nexus cannot use stops the run with the reason; the file is written whole, replacing a
  symbolic link instead of following it.
- Settings in `nexus.json` at the project root: `check.skip-checks` turns checks off,
  `check.skip-paths` leaves out the findings in files and directories (with `*` and `?`),
  `check.baseline` moves the baseline, and `check.fail-on-resolved` fails the run when the
  baseline accepts a finding that is gone.
- `check --format=github`: GitHub Actions annotations that put each finding on its line of
  the pull request, with files named from the root of the repository, the columns not
  checked and resolved baseline entries as notices, and project text escaped so that it
  cannot start a workflow command.
- `check/action.yml`, a GitHub Action that runs `check --format=github` on a pull request,
  writes the summary to the job summary and fails on new findings; CI runs it on the
  library fixture. A setting Nexus does not know, a check that does
  not exist, a path that leaves the project, or a settings file or baseline directory
  linked outside it stops `check` with the reason.
- `nexus contract`, which prints the JSON each API resource gives, reading the source only:
  every field its `toArray()` returns, as `JsonResource` resolves it, with the JSON it holds
  around the models the resource wraps, typed as `Model::getAttribute()` reads each
  attribute: the return type of its accessor, its cast (enums, custom casts and the casts
  Laravel adds for an incrementing key and soft deletes included), a date for a timestamp,
  or its column as the driver of the model's connection gives it, which
  `config/database.php` and `.env.example` name, and its relation; a member of an attribute
  by the object it holds: a format or a part of a date, the value or the name of a case of
  an enum, an attribute of the model a relation to one model loads, a count or a test of the
  collection a relation to many models loads, the lists `pluck()`, `map()` and `values()`
  give of the models it loads; a variable `toArray()` sets once, ahead of the array, gives
  what it was set to, and a member of what it holds, or of the relation a closure is passed,
  is typed the same way; a variable set to `$this->resource`, and to nothing else, reads the
  attributes of the model as `$this` does; a function of PHP, as `number_format()`, gives
  the type PHP declares it to return; the value or the name of a case the code names, as
  `PostStatus::Draft->value`, follows its enum; a method of a disk, as
  `Storage::disk('public')->url($path)`, gives what Laravel's filesystem returns; a date the
  code makes, as `now()` or `Carbon::parse($day)`, and its members are typed as those of an
  attribute are; a method the resource declares gives the type it declares to return, or the
  array its code builds; a nested resource keeps what it wraps. A field the JSON may lack is
  marked, and where Nexus cannot tell the JSON it says why and where. `--format=json` gives
  the contract as a tree for tools, and `--format=openapi` as an OpenAPI 3.1 document with a
  schema for each resource, which a conformance test holds against the JSON real resources
  give. `--format=typescript` writes it as a TypeScript type for each resource, which a
  conformance test compiles the same JSON against with `tsc --strict`. An object that may go
  without every field may also be `[]`, as PHP writes an empty array.
- `nexus contract:changes --base=<revision>`, which compares the JSON each API resource
  gives with the JSON it gave at the merge base of the revision and HEAD, both read from the
  source only: git reads the files of that commit from its objects (`merge-base`, `ls-tree`,
  `cat-file`) into `.nexus/base` for the run, so neither the repository nor the work tree
  changes, and a path of a commit that would lead out of it is refused. It lists each
  resource and field that came, went, may now be missing or holds other JSON, and says
  whether a client of the contract at the base breaks: when the JSON may be JSON that
  contract does not allow, which a test holds against samples of the JSON a change gives. It
  exits with 1 on a change that breaks a client, and writes text, JSON or GitHub
  annotations. The `contract` directory is a GitHub Action that runs it on a pull request
  against the branch it targets; CI runs it on the library fixture.
- `nexus graph`, which builds the graph without writing the index and answers a question
  about it: `--find` and `--kind` list nodes, and `--node` shows one node, named by its id
  or by its name alone, with its attributes and the edges that leave it and arrive at it, as
  text or JSON.
- `nexus mcp`, a Model Context Protocol server over standard input and output for coding
  agents, with tools that each run a command of Nexus and give its JSON report:
  `nexus_impact` (a change not made yet, or the changes since a revision),
  `nexus_graph_find`, `nexus_graph_node`, `nexus_check`, `nexus_contract` and
  `nexus_contract_changes`. It speaks to clients of the revisions with the `initialize`
  handshake and of revision 2026-07-28, and a conformance test drives it with the client of
  the official MCP SDK.
- `writes` edges in the graph: each action, job and listener is linked to the models whose
  rows its code writes, through `save()`, `update()`, `delete()`, `create()` and their kin
  on a model, its class, a query of it or a relation to it, quiet variants and mass updates
  included, with the line of the call. A conformance test makes every such call on a real
  database. The summary of `analyze` counts them (`model_writes` in JSON).
- `nexus rules`, which holds the routes of a project against rules it sets under `rules` in
  `nexus.json`: the routes a rule is about, by URI, method, middleware and the models their
  code writes or uses, must have the middleware the rule requires, all of a list or one of
  it, with `*` in a pattern for any text, each middleware matched by its class and by each
  alias of it, as the router resolves the aliases Laravel, an HTTP kernel and
  `bootstrap/app.php` give. It lists each route that breaks a rule with its action and the
  line of the write that makes the rule about it, as text, JSON or GitHub annotations, exits
  with 1 on a violation, and notes what a rule could not hold. The MCP server offers it as
  the tool `nexus_rules`.
- `"authorization": true` in the `require` of a rule: the route must ask whether the user
  may, by a `can` middleware or in the code its action runs, where Nexus finds calls of the
  gate, `authorize()`, `can()` and their kin, and a form request whose `authorize()` does
  more than return true. The action node keeps the first such line as `authorizes`.
- Text and JSON reports, `--php` to run the project's artisan with another PHP, and
  `--static` to read the source only and never run project code. Every report shows text
  from the project without letting it control the terminal or reorder what is shown.
  `bin/nexus` raises PHP's memory limit to 1 GiB when it is lower.
- `NEXUS_JIT=1` makes `bin/nexus` and the backtests start PHP again with OPcache and its JIT
  compiler on, which makes a run on a large project about two fifths faster; a PHP that
  cannot says why and runs on without it. The GitHub Actions ask for it by default, and
  their `jit` input turns it off.
- A backtest that replays the history of open-source Laravel applications and checks every
  change `impact` places against an independent oracle. Both backtests raise PHP's memory
  limit as `bin/nexus` does, so they measure Nexus in the memory it runs in.
- A test backtest (`benchmark/test-backtest`) that replays the history of a Laravel
  application against its own tests: it runs every test before each commit with coverage,
  then the same tests on the code the commit left, and checks that the command `impact`
  prints runs each test the change broke, with the share of the suite it runs. Unlike the
  backtest, it runs the project's code.
