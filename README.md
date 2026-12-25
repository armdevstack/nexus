# Nexus for Laravel

[![CI](https://github.com/armdevstack/nexus/actions/workflows/ci.yml/badge.svg)](https://github.com/armdevstack/nexus/actions/workflows/ci.yml)

**See what a change will break in a Laravel application before it reaches production.**

Nexus for Laravel reads a Laravel project and builds a graph of it: routes, the controller
actions behind them, Eloquent models, database tables and columns, foreign keys, and the
migrations that shaped them. Every fact in the graph points back to the file and line it
came from and says how sure Nexus is about it. The graph is stored in a local SQLite index
that other commands, CI jobs and AI coding agents can query.

> **Status: early (0.1.2).** `analyze`, `impact`, the selection of tests from a coverage
> report, the pull request comment, the contract checks and the API contract with its
> breaking changes work today; options and output may still change between minor versions.
> What comes next is in the [Roadmap](#roadmap).

## Contents

- [Why](#why)
- [What it does today](#what-it-does-today)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [How it works](#how-it-works)
- [The graph](#the-graph)
- [The index](#the-index)
- [Diagnostics](#diagnostics)
- [Safety and privacy](#safety-and-privacy)
- [Accuracy](#accuracy)
- [Known limitations](#known-limitations)
- [Roadmap](#roadmap)
- [Development](#development)
- [License](#license)

## Why

In a small Laravel app one person remembers how everything connects. In a large one that
knowledge is spread across migrations, models, routes, tests and the heads of the people who
wrote them. Then a "small" change to a column breaks an API response, a job and two screens
nobody thought about.

Static analysers such as PHPStan and Larastan check types inside PHP code. Nexus works one
level up: it connects the layers of a Laravel application to each other, so the question
"what depends on this?" has an answer you can check, with evidence, before merge.

## What it does today

- **Shows the impact of a change before merge.** `nexus impact --base=main` lists the
  routes, controller actions, jobs, event listeners, model observers, models, tables and
  migrations that the changes since `main` can affect, each with the path from the changed
  line and a confidence.
- **Lists the tests to run for a change.** Given a coverage report of your test suite,
  `impact --coverage` names the tests that ran the changed code or an action, a job or a
  listener the change reaches, and the changed code no test runs.
- **Writes that coverage report.** `nexus coverage` runs your tests with PCOV or Xdebug and
  keeps the report in `.nexus/coverage`.
- **Comments on pull requests.** A GitHub Action posts the impact and the tests to run on
  every pull request, and keeps the comment up to date.
- **Checks that models and API resources agree with the schema.** `nexus check` finds
  accessors that cannot take the null their column allows, `@property` types that declare
  such a column never null, fillable attributes, defaults and resource fields left on a
  column a migration dropped or renamed, casts left on the old name of a renamed column, and
  timestamp and soft delete columns a table lacks, and the keys of relations a table lacks.
  Each check is proven against real Eloquent, and it reads the source only. A baseline of
  accepted findings lets a project take it up with findings it cannot fix at once: `check`
  then fails only on new ones. `nexus.json` turns checks off and leaves paths out, and a
  GitHub Action puts each finding on its line of the pull request.
- **Tells the JSON each API resource gives.** `nexus contract` lists the fields of every API
  resource with the JSON each holds, typed from the accessors, casts and columns of the
  models it wraps and the database the project uses, each rule proven against real Eloquent
  and `JsonResource`. Where it cannot tell, it says why. It writes the contract as text,
  JSON, an OpenAPI 3.1 document or TypeScript types, and reads the source only.
  `nexus contract:changes --base=main` lists what changed in that JSON since the base and
  fails on a change that breaks a client of the contract there.
- **Replays every migration** in order and rebuilds the final database schema: tables,
  columns with their types and nullability, foreign keys, renames and drops.
- **Finds every Eloquent model** in the project, through any depth of inheritance, and maps
  it to its table exactly the way Eloquent does.
- **Reads every route** from the application itself and links it to the controller method
  that handles it, with the method's file and line.
- **Links each controller action to the models its code uses**, following its helper
  methods, its traits, the services, repositories, enums and models it calls, and the
  observers of the models it writes and the closures those models register for their
  events, with the line that names each model.
- **Tells which code writes which model.** Each action, job and listener is linked to the
  models whose rows its code inserts, updates or deletes, with the line of the call, checked
  against a real database.
- **Links each API resource to the models it wraps**, from `#[UseResource]`, a `@mixin` tag,
  Laravel's naming rule, and the places that create the resource from a query of a model.
- **Records evidence and confidence** for every relation: `certain` when the code states it,
  `inferred` when it follows a Laravel convention.
- **Reports what it could not understand** instead of guessing or crashing, with the exact
  location.
- **Writes a SQLite index** and prints a text summary or the whole graph as JSON.
- **Tells what a change would reach before it is made.** `nexus impact
  --of='App\Models\Post::publish'` follows a method, a class or a table that is about to
  change as it follows a diff, so a person or a coding agent can look before editing.
- **Holds routes against rules of your own.** `nexus rules` checks rules a project writes in
  `nexus.json`, such as "a route that writes `users` asks whether the user may" or
  "everything under `admin/` is behind `auth`", and lists each route that breaks one, with
  the line of the write that makes the rule about it.
- **Serves coding agents over MCP.** `nexus mcp` is a Model Context Protocol server: an
  agent asks it what a change would reach before editing, what a model or a table is tied
  to, whether the models still agree with the schema and what JSON the API gives, and gets
  the JSON reports of Nexus as answers.
- **Answers questions about the graph.** `nexus graph --find=post` lists the nodes a text
  finds, and `nexus graph --node=posts` shows a node with every edge that leaves it and
  arrives at it, as text or JSON, so a person or a coding agent can ask what a table, a
  model or a route is tied to instead of searching the text of the project.

Tested on [Firefly III](https://github.com/firefly-iii/firefly-iii), a large Laravel 13
application: 1,223 PHP files and 61 migrations read in about 1.2 seconds on an Apple M4,
giving 51 models, 79 tables, 618 columns and 100 foreign keys. Routes were not collected in
that run: Firefly III needs PHP 8.5 and a configured environment to boot.

## Requirements

**To run Nexus**

- PHP 8.4, 8.5 or 8.6
- Extensions: `pdo_sqlite`, `mbstring`, `ctype` (all enabled in most PHP builds)
- Composer 2
- Memory: `bin/nexus` raises PHP's memory limit to 1 GiB when it is lower, as Composer does,
  since the syntax tree of a large generated class takes far more memory than its source.
- Optional, for speed: OPcache and the `pcntl` extension, to run with PHP's JIT compiler
  (see [Speed](#speed)).

**The project you analyse**

- A Laravel application: a directory with an `artisan` file and a `composer.json` that
  requires `laravel/framework`.
- Classes, models and migrations are read from source, so they need nothing else. Project
  code may use newer PHP syntax than the PHP running Nexus.
- Routes are read by booting the application, so route discovery also needs the project's
  `vendor/` directory, an environment it can boot with, and a PHP version the project
  supports (see `--php`).
- `nexus coverage` runs the tests, so it needs the same, Pest or PHPUnit installed in the
  project, and the PCOV or Xdebug extension in the PHP that runs them.

## Installation

Install Nexus as a development dependency of your project:

```bash
composer require --dev armdevstack/nexus
vendor/bin/nexus analyze
```

Or run it from a checkout of this repository, on any project:

```bash
git clone https://github.com/armdevstack/nexus.git
cd nexus
composer install
bin/nexus analyze /path/to/your/laravel-app
```

Add the index directory to your project's `.gitignore`:

```gitignore
/.nexus/
```

## Usage

```
bin/nexus analyze [options] [--] [<path>]
```

| Argument / option | Default | Meaning |
|---|---|---|
| `path` | `.` | The Laravel project to analyse. |
| `--format=text\|json` | `text` | Human summary, or the whole graph as JSON on standard output. |
| `--index=PATH` | `<project>/.nexus/index.sqlite` | Where to write the SQLite index. |
| `--php=BINARY` | the PHP running Nexus | PHP binary that runs the project's `artisan`: a path (`/opt/homebrew/opt/php@8.5/bin/php`) or a name on the `PATH` (`php8.5`). Use it when the project needs another PHP version. |
| `--static` | | Read the source only and never run project code. Routes are not collected, and a notice says so. Use it for code you do not trust, such as a pull request from a fork. |
| `-v` | | Show every diagnostic instead of the first 20. |

**Exit codes:** `0` the analysis finished (diagnostics may still be present), `1` the
directory is not a Laravel project, the `--php` binary is not executable, or the index
cannot be written, `2` invalid option value. Errors go to standard error, so standard
output carries only the report.

### Impact of a change

```
bin/nexus impact (--base=<revision> | --of=<change>...) [options] [--] [<path>]
```

`impact` analyses the project as `analyze` does, without writing the index, then measures
what changed since `--base`, or takes the changes `--of` names before they are made, and
follows them through the graph. It takes the same `path`, `--format` (`text`, `json`, or
`markdown`), `--php` and `--static` options, and:

| Option | Meaning |
|---|---|
| `--base=REVISION` | The branch, tag or commit the changes are measured from, for example `main` or `origin/main`. Required unless `--of` names the changes. |
| `--of=CHANGE` | Instead of `--base`, a change not made yet, once for each: see [A change not made yet](#a-change-not-made-yet). |
| `--coverage=DIRECTORY` | A coverage report of the tests, written by `phpunit --coverage-xml=DIRECTORY` or `pest --coverage-xml=DIRECTORY`, to list the tests to run. Without it, `impact` reads `.nexus/coverage` when [`nexus coverage`](#coverage-report) wrote a report there. See [Tests to run](#tests-to-run). |

The changes are those from the point where the current branch left the base to the files on
disk, so commits made on the base since then do not count, and uncommitted and new files
do. The files Nexus writes in `.nexus` never count. On a copy of `tests/Fixtures/blog` where
one repository method and the post model's `$fillable` changed:

```
$ bin/nexus impact --base=main

 Changed: 1 method, 1 class outside its methods, 1 other file.

 ------------ -------
  Affected     Count
 ------------ -------
  Routes       5
  Actions      4
  Jobs         0
  Listeners    1
  Resources    1
  Models       1
  Tables       0
  Migrations   0
 ------------ -------

Routes
------

 --------------------------- ------------ --------------------------------------------------------------------------------------------------------
  Route                       Confidence   Because
 --------------------------- ------------ --------------------------------------------------------------------------------------------------------
  GET /archived-posts         inferred     model Post (app/Models/Post.php:12) → ArchivedPostController@index
  GET /posts                  inferred     model Post (app/Models/Post.php:12) → PostController@index
  GET /posts/{post}           inferred     EloquentTagRepository::forPost() (app/Repositories/EloquentTagRepository.php:14) → PostController@show
  GET admin.blog.test/posts   inferred     model Post (app/Models/Post.php:12) → PostController@index
  POST /posts                 inferred     Post (app/Models/Post.php:12) → PostController@store
 --------------------------- ------------ --------------------------------------------------------------------------------------------------------
  ...

Not traced
----------

 Nexus cannot follow every change in these files yet:
 * README.md

 [OK] 5 routes, 1 listener and 1 resource may be affected. Measured in 0.09 s.
```

The jobs, the listeners and the [resources](#resources) show when the project has any,
after the actions; the last line counts them beside the routes, as in
`5 routes, 1 job, 2 listeners and 1 resource may be affected.` A resource is the JSON the
consumers of an API read, so one the change reaches is a change they may see.

`--format=markdown` prints the same as GitHub Markdown, for a pull request comment or a job
summary: the counts, then each kind of node folded in a table with its path, the tests to
run with the command that runs them, and the files not traced. It has no timings, so the
same change gives the same comment. Names from the project (routes, files, test names,
warnings) are written as code, so nothing in them becomes a link, HTML or a mention.

`--format=json` prints the changes as Nexus placed them (`code`, `nodes`, `config` for the
changed config values, `views` for the changed views, `not_traced`, and `cosmetic` for files
whose code does the same),
every affected node with its
confidence, the changed line it comes from and the full path of node ids, and the
diagnostics of the analysis. If the analysis has warnings, for example the application did
not boot and routes were not collected, the text report shows them first, because they
limit what the impact can show.

### A change not made yet

`--of` asks what a change would reach before a line of it is written, which is the question
of a person about to touch a method, and of a coding agent about to edit one. It names what
is to change, once for each thing:

| Name | The change |
|---|---|
| `App\Models\Post::publish` | In the method, as if its code changed. The class, trait, interface or enum must declare the method itself. |
| `App\Models\Post` | In the body of the class, trait, interface or enum, which reaches every method run on it. |
| `table:posts`, `posts` | In a node of the graph, by its id or by its name alone, as [`graph`](#graph-questions) takes it: a table or a migration changes as a node; a model, a job or a resource as its class, and an action or a listener as its method. |
| `posts.title` | A column stands for its table, which is what the graph ties models to. |

```
$ bin/nexus impact tests/Fixtures/blog --of='App\Repositories\EloquentTagRepository::forPost' --of=comments

 Changed: 1 method, 1 table.
 ------------ -------
  Affected     Count
 ------------ -------
  Routes       1
  Actions      1
  Jobs         0
  Listeners    0
  Resources    0
  Models       1
  Tables       1
  Migrations   0
 ------------ -------

Routes
------

 ------------------- ------------ --------------------------------------------------------------------------------------------------------
  Route               Confidence   Because
 ------------------- ------------ --------------------------------------------------------------------------------------------------------
  GET /posts/{post}   inferred     EloquentTagRepository::forPost() (app/Repositories/EloquentTagRepository.php:12) → PostController@show
 ------------------- ------------ --------------------------------------------------------------------------------------------------------

Actions
-------

 ------------------------------------------ ------------ ----------------------------------------------------------------------------------
  Action                                     Confidence   Because
 ------------------------------------------ ------------ ----------------------------------------------------------------------------------
  App\Http\Controllers\PostController@show   inferred     EloquentTagRepository::forPost() (app/Repositories/EloquentTagRepository.php:12)
 ------------------------------------------ ------------ ----------------------------------------------------------------------------------

Models
------

 -------------------- ------------ -------------------------------------------------------------------------------------
  Model                Confidence   Because
 -------------------- ------------ -------------------------------------------------------------------------------------
  App\Models\Comment   inferred     table comments (database/migrations/2024_02_02_000000_create_comments_table.php:12)
 -------------------- ------------ -------------------------------------------------------------------------------------

Tables
------

 ---------- ------------ -------------------------------------------------------------------------------
  Table      Confidence   Because
 ---------- ------------ -------------------------------------------------------------------------------
  comments   certain      changed at database/migrations/2024_02_02_000000_create_comments_table.php:12
 ---------- ------------ -------------------------------------------------------------------------------

 [OK] 1 route may be affected. Measured in 0.08 s.
```

The changes are followed exactly as those of a diff are, with the same confidence and the
same tests to run from a coverage report, and the reports say `Changes: named, not made yet`
where they name the base; the JSON report has `"base": null`. A name that stands for nothing
Nexus read, a method the class only inherits, a name several nodes share and a node no line
of the source declares, such as a route, end the run with exit code `1` and say what to name
instead. Naming nothing, or both `--base` and `--of`, is exit code `2`.

### Tests to run

With a coverage report of the test suite, `impact` also lists the tests to run for the
change. The report is the XML one PHPUnit writes, which records each test that ran each
line; `impact` reads it and runs nothing. Write it once on the base branch, for example in
CI on every merge to `main`, with a coverage driver (PCOV or Xdebug) installed: with
[`nexus coverage`](#coverage-report), or with the test runner itself:

```
php artisan test --coverage-xml=build/coverage-xml    # or vendor/bin/phpunit, vendor/bin/pest
```

A report written on a CI runner works on your machine: Nexus finds its source directory in
the project by the last directories of the path. On the same change as above:

```
$ bin/nexus impact --base=main --coverage=build/coverage-xml

Tests to run
------------

 --------------------------------------- ---------------------------------- ------------ ---------------------------------------------------------------------------------------------
  Test                                    File                               Confidence   Because
 --------------------------------------- ---------------------------------- ------------ ---------------------------------------------------------------------------------------------
  it lists the newest posts first         tests/Feature/PostTest.php         inferred     ran App\Http\Controllers\PostController::index, which the change in App\Models\Post reaches
  it shows a post with its comments       tests/Feature/PostTest.php         observed     ran App\Repositories\EloquentTagRepository::forPost
  test_it_files_a_new_post_in_the_inbox   tests/Unit/PostPublisherTest.php   inferred     ran App\Models\Post, whose class body changed
 --------------------------------------- ---------------------------------- ------------ ---------------------------------------------------------------------------------------------

 Run them: php artisan test tests/Feature/PostTest.php tests/Unit/PostPublisherTest.php --filter '/^(?:Tests\\Feature\\PostTest::(?:it lists the newest posts first|it shows a post with its comments)|Tests\\Unit\\PostPublisherTest::(?:test_it_files_a_new_post_in_the_inbox))(?: with data set .*)?$/'

 [OK] 5 routes may be affected. 3 tests to run. Measured in 0.08 s.
```

Pest tests show the description you wrote, `describe()` blocks included, read from the test
file without running it; PHPUnit tests show their method name, with the data set. The
command runs the selected tests and not the rest of their files: their files, and a
`--filter` that matches each test by the name PHPUnit gives it, its class and method, or
Pest, the class it prints and the description, with every data set of the test. A changed
test file the report lists no test of, such as a new one, runs whole, by the classes it
declares or the one Pest declares for it; when Nexus cannot read one, the command runs the
files whole, without `--filter`. When a file every test can depend on changed
(`composer.json`, `composer.lock`, `phpunit.xml`, `.env.testing`, an abstract test class, or
a file beside the tests such as `tests/TestCase.php` or `tests/Pest.php`), the report says
to run every test, and still lists the tests that ran the changed code, to run first. Below
the table it lists the changed code no test ran, and the changed files the report does not
cover, such as Blade views, translations or files outside its source directory: no test is
selected for them, so check them yourself.

`--format=json` adds a `tests` object: `run` (each test's `id`, `name`, `file`, `confidence`
and `because`), `run_every_test`, `files` to pass to the test runner, `filter` to pass to
its `--filter` (null when every test, or the files, are to run whole),
`every_test_has_a_file` (false when a selected test, such as a PHPT test, is in a file Nexus
cannot find, so `files` leaves it out), `unknown_test_files`, `untested`, `not_covered` and
`shared`.

### Pull request report

The repository is also a GitHub Action. On a pull request it runs
`impact --format=markdown` against the pull request's base branch, writes the report to the
job summary and posts it as a comment, which it updates on every push instead of adding a
new one:

```yaml
name: Impact

on: pull_request

permissions:
    contents: read
    pull-requests: write

jobs:
    impact:
        runs-on: ubuntu-latest
        steps:
            - uses: actions/checkout@v7
              with:
                  fetch-depth: 0    # the history back to where the branch left its base
            - uses: shivammathur/setup-php@v2
              with:
                  php-version: '8.4'
            - run: composer install --no-interaction --no-progress
            - uses: armdevstack/nexus@v0.1.2
```

| Input | Default | Meaning |
|---|---|---|
| `path` | `.` | The Laravel project, relative to the repository root. |
| `base` | `origin/<base branch>` of the pull request | The revision the changes are measured from; required outside a pull request. |
| `coverage` | `.nexus/coverage` when it holds a report | A coverage report of the tests, to list the tests to run. |
| `static` | `false` | `true` reads the source only and never runs project code; routes are then not collected. |
| `php` | `php` | The PHP binary that runs Nexus and the project's artisan. |
| `jit` | `true` | `false` runs Nexus without PHP's JIT compiler (see [Speed](#speed)). |
| `comment` | `true` | `false` writes the job summary only. |
| `token` | `github.token` | The token that posts the comment. |

The action's output `report` is the path of the Markdown file. Posting the comment needs
the `pull-requests: write` permission; a pull request from a fork gets a read-only token,
so for it the report stays in the job summary and the step says why. Inputs reach the
action's scripts as environment variables, never as text inside them, so a branch name
cannot inject a command. The step updates only a comment its own token posted, so a comment
that copies the report's marker cannot take the report over or stop it from being posted.

Run the action on `pull_request`, as above, never on `pull_request_target` with the pull
request's own code checked out: that trigger gives the job a token that can write and the
repository's secrets, and without `static: true` artisan boots the pull request's code with
them. CI of this repository runs the action on `tests/Fixtures/blog`.

### Coverage report

```
bin/nexus coverage [--php=BINARY] [--] [<path>]
```

`coverage` runs every test of the project and keeps the XML coverage report they write in
`.nexus/coverage`, where `impact` reads it when no `--coverage` is given. It runs
`vendor/bin/pest`, or `vendor/bin/phpunit` when the project has no Pest, with
`--coverage-xml`, and prints what the runner prints as it runs:

```
$ bin/nexus coverage

 Running the tests with Pest and PCOV, on /opt/homebrew/bin/php.

   PASS  Tests\Feature\PostTest
  ✓ it lists the newest posts first
  ✓ it shows a post with its comments
  ...

 [OK] Wrote the coverage report of 6 tests over 10 files to .nexus/coverage in 2.4 s.
```

| Argument / option | Default | Meaning |
|---|---|---|
| `path` | `.` | The Laravel project whose tests to run. |
| `--php=BINARY` | the PHP running Nexus | The PHP that runs the tests. It needs the PCOV or Xdebug extension; Nexus checks before it starts any test. |

- **The driver records the whole project.** With PCOV, Nexus sets `pcov.directory` to the
  project root and leaves out `vendor/`: on its own PCOV records only `app/` in a Laravel
  project, so lines in `routes/` or `database/` would count as never run even when
  `phpunit.xml` lists them. Xdebug runs in its `coverage` mode.
- **Which code counts** is what the `<source>` element of `phpunit.xml` names. Laravel's
  default names only `app/`.
- **The last report stays until a new one is whole.** The runner writes into
  `.nexus/coverage.partial`, which takes the place of the last report only when it holds a
  readable report. A run that breaks off, or writes no report, leaves the last one as it
  was.
- **There is no timeout**: the run takes as long as your tests do. Stop it with Ctrl-C.

**Exit codes:** `0` every test passed and the report was written; `1` the directory is not
a Laravel project, it has no `vendor/bin/pest` or `vendor/bin/phpunit`, its PHP has no
coverage driver, or the run wrote no report; also `1` when tests failed, and then the
report of the tests that ran is kept.

### Contract checks

```
bin/nexus check [--format=text|json|github] [--baseline=<file>] [--generate-baseline] [--] [<path>]
```

`check` reads the migrations, the models and the API resources, never running project code,
and lists every place where a model or an API resource breaks what the schema sets. Nine
checks run today.

`nullable-column-accessor`: the accessor of a column the migrations make nullable must take
null. Eloquent passes the raw value of the column to the accessor, so one declared to take
`string $value` throws a `TypeError` on every row where the column is `NULL`, wherever the
attribute is read: in code, in `toArray()` and in every JSON response with the model. It
happens when a migration makes a column nullable and the accessor stays as it was:

```
$ bin/nexus check tests/Fixtures/library
...
dropped-column-default
----------------------

 app/Models/Author.php:21
   authors.bio is renamed to biography, but App\Models\Author gives bio a default in $attributes: every new model starts with it, and saving one then fails on the missing column.
   Because of database/migrations/2025_04_01_000000_rename_bio_to_biography.php:12

dropped-column-fillable
-----------------------

 app/Models/Author.php:19
   authors.bio is renamed to biography, but App\Models\Author lists bio as fillable: create(), update() and fill() set it from their input, and saving the model then fails on the missing column.
   Because of database/migrations/2025_04_01_000000_rename_bio_to_biography.php:12

dropped-column-resource
-----------------------

 app/Http/Resources/AuthorResource.php:18
   authors.joined_at is renamed to registered_at, but App\Http\Resources\AuthorResource reads joined_at from App\Models\Author: the attribute is always null, or throws a MissingAttributeException where Model::preventAccessingMissingAttributes() is on, so the field built from it is null or left out of every response.
   Because of database/migrations/2025_05_01_000000_rename_joined_at_to_registered_at.php:12

missing-timestamp-column
------------------------

 app/Models/Genre.php:7
   genres has no column updated_at, but App\Models\Genre uses timestamps: Eloquent sets updated_at on every insert and update, which fails on the missing column.
   Because of database/migrations/2025_06_01_000000_create_genres_table.php:11

nullable-column-accessor
------------------------

 app/Models/Book.php:25
   books.isbn is nullable, but the accessor App\Models\Book::isbn() takes it as string: reading the attribute where the column is NULL throws a TypeError.
   Because of database/migrations/2025_02_01_000000_make_isbn_optional.php:12

 app/Models/Concerns/HasPublicationDate.php:12
   books.published_on is nullable, but the accessor App\Models\Concerns\HasPublicationDate::publishedOn() takes it as string: reading the attribute where the column is NULL throws a TypeError.
   Because of database/migrations/2025_01_02_000000_create_books_table.php:17

nullable-column-property
------------------------

 app/Http/Resources/AuthorResource.php:9
   authors.website is nullable, but App\Http\Resources\AuthorResource declares @property string $website for what it reads from App\Models\Author: PHPStan and IDEs take the attribute for never null and miss the code that breaks on NULL.
   Because of database/migrations/2025_03_01_000000_add_website_to_authors.php:12

 app/Models/Author.php:13
   authors.website is nullable, but App\Models\Author declares @property string $website: PHPStan and IDEs take the attribute for never null and miss the code that breaks on NULL.
   Because of database/migrations/2025_03_01_000000_add_website_to_authors.php:12

renamed-column-cast
-------------------

 app/Models/Author.php:23
   authors.joined_at is renamed to registered_at, but App\Models\Author still casts joined_at, and registered_at has no cast: Eloquent reads registered_at as the database returns it, without the cast datetime.
   Because of database/migrations/2025_05_01_000000_rename_joined_at_to_registered_at.php:12

Not checked
-----------

 * nullable-column-accessor app/Models/Book.php:30 books.subtitle is not checked. Nexus cannot read what the accessor App\Models\Book::subtitle() takes: ...

 [ERROR] 9 findings in 3 models and 1 API resource. Checked in 0.04 s.
```

`nullable-column-property`: the PHPDoc of a model, or of an API resource that reads the
model, must not declare a nullable column never null. PHPStan and IDEs trust
`@property string $website`, so they miss the code that breaks where the column is `NULL`: a
method called on the attribute, a typed parameter it is passed to. In a resource, the tag
types `$this->website`, which reads the attribute of each model the resource wraps; a
property the resource declares itself is its own. Eloquent reads a `NULL` column as `null`
unless an accessor or a cast class decides otherwise, so an attribute with an accessor is
left to the accessor check, and one whose cast class Nexus does not read is not checked. The
test suite reads every resource case on a real database through a real `JsonResource`.
Pixelfed types its admin resources this way: 17 of their tags declare a nullable column,
such as `profiles.username` or `import_posts.status_id`, never null.

`dropped-column-fillable`: a model must not let `fill()` set a column a migration dropped or
renamed. `create()`, `update()` and `fill()` set every fillable attribute their input holds,
so when a form or an API request still sends `bio` after a migration renamed it to
`biography`, saving the model fails on the missing column. It happens when a migration
removes a column and `$fillable` stays as it was. A mutator or a cast class may send the
value to other columns, so such an attribute is not checked; a JSON path such as
`options->theme` is checked against its column, `options`. The test suite saves every case
with Eloquent on a real database, which must fail on the column exactly where Nexus reports.

`dropped-column-default`: a model must not give a default to a column a migration dropped or
renamed. Every new model starts with the attributes of `$attributes`, and those `defaults()`
returns where the model uses `HasDefaultAttributes`, and inserts them as they are, past
mutators and casts, so `Author::create()` fails on the missing column wherever the
model is created. A model that overrides `save()` or another method the insert goes through
may leave the default out, so its defaults are not checked. The test suite proves every case
on a real database too.

`renamed-column-cast`: a cast must follow its column through a rename. When a migration
renames `joined_at` to `registered_at` and the model still casts `joined_at`, Eloquent reads
`registered_at` as the database returns it: a string where the code calls `->format()`, a
JSON string where it expects an array, and for `encrypted` the stored ciphertext on a read
and the plain value on a write, which is then saved unencrypted. A column renamed more than
once is followed to the name it has now. A cast left on a column that was dropped does no
harm and is not reported, and neither is a rename whose new name has an accessor. A cast
class of the project may build its attribute from other columns, whatever the attribute is
called, so its attribute is not checked. The test suite loads every case from a real
database, where Eloquent must leave the new name uncast exactly where Nexus reports.

`missing-timestamp-column`: the table of a model that uses timestamps must have the columns
Eloquent sets. A model sets `created_at` on every insert and `updated_at` on every insert
and update unless it turns them off, so a table without the column makes each of those fail.
It happens when a table is created without `timestamps()` and the model does not say
`public $timestamps = false`. Nexus claims a column is missing only where it read every
change the migrations make to the table: a table that raw SQL, a macro or a name it could
not read may change is noted instead. A table no migration creates is not checked; "Not
read" lists the model that maps to it. Pivot models are left out, since the relation that
makes them decides their timestamps. The test suite saves every case on a real database.

`missing-soft-delete-column`: the table of a model that uses `SoftDeletes` must have the
column the trait filters on, `deleted_at` or the one the `DELETED_AT` constant names. Every
query of such a model asks for the rows where that column is null, so without it
`Post::all()`, `find()` and every relation to the model fail. It happens when the trait is
added and the migration with `softDeletes()` is not. The trait counts wherever the model
takes it from: its own body, a parent or a trait of the project. As with timestamps, a table
Nexus did not read in full is noted instead, and the test suite runs every case against a
real database.

`missing-relation-key-column`: the tables of a model and of the models its relations give
must have the columns the relations join by. Eloquent reads the foreign key of a
`belongsTo()` and the local key of a `hasOne()` or `hasMany()` from the model, so where the
table lacks it the key reads as null and the relation finds nothing, without an error; it
names the owner key of a `belongsTo()` and the foreign key of a `hasOne()` or `hasMany()` in
the query of the relation, which fails where the table lacks it. It happens when a migration
drops or renames a key a relation still uses, or when a relation passes its keys in the
wrong order. The keys are those Eloquent takes: the ones the call passes, by position or by
name, else the name of the relation or of the model and the key name of a model, from
`$primaryKey` or `#[Table]`. A key Nexus cannot tell, an accessor of the key, a model whose
query a builder or global scopes of its own may join to another table, and a table Nexus did
not read in full are noted instead; a model whose table no migration creates, such as one of
a package, is not checked, and neither are `belongsToMany()`, the morph relations and the
relations through another model. The test suite holds every relation against the one the
installed Eloquent makes, and runs every case on a real database, where the relation must
find nothing, or its query fail, exactly where Nexus reports.

`dropped-column-resource`: an API resource must not read a column a migration dropped or
renamed from the model it wraps. `$this->joined_at` in a resource reads the attribute of the
model, which has none after `joined_at` became `registered_at`, so the field is `null`, or
left out with `whenNotNull()`, in every response, and API clients take that for data. The
resource is held against each model it wraps (see [Resources](#resources)), and its reads
are `$this->name`, `$this['name']`, `$this->resource->name` and `$this->resource['name']`,
also through a variable a method sets to `$this->resource` and to nothing else (`$author =
$this->resource`), in its own methods, its traits and its parents. An attribute the model
makes with an accessor or a relation is no column and is not reported; a cast class of the
project, a model or a resource that passes reads on its own way, a resource that also wraps
a model whose table has the column or is unknown, a resource created from a query that picks
or adds columns of its own (`select()`, `withCount()`, a join), and a name like
`comments_count` for a relation `comments()` of the model are noted instead: the query may
give the attribute. The test suite turns every case into an array through a real
`JsonResource` while `Model::preventAccessingMissingAttributes()` is on: Eloquent must find
the attribute missing exactly where Nexus reports.

- **Accessors as Eloquent finds them:** a `get{Name}Attribute()` method first, else a method
  declared to return `Attribute` (or `?Attribute`, `Attribute|null`) and made with a getter
  (`Attribute::make()`, `Attribute::get()` or `new Attribute()`, cached or not), in the
  model, a trait it uses or a parent. An abstract declaration is passed over for the one PHP
  runs. A method that returns a relation, or declares no return type, is not an accessor, as
  in Eloquent. The test suite loads every case into Eloquent itself and requires the same
  accessor and the same `TypeError`.
- **`@property` as PHPStan reads them:** `@property`, `@property-read` and their `@phpstan-`
  forms, parsed with PHPStan's own PHPDoc parser, from the model, then its traits, then its
  parents. `@property-write` declares nothing to read. `null`, `mixed`, `empty` and nullable
  types include null; a type alias, a template, a class constant, an offset or `value-of<>`
  is declared elsewhere, so its column is noted instead.
- **Casts as Eloquent builds them:** `$casts`, `casts()` (with `parent::casts()`, spreads
  and `array_merge()`) and the `mergeCasts()` calls in the methods of the model, its traits
  and its parents. In a parent or a trait, `static::` and `$this` name the model, so only
  what `self::` names is read there. Primitive cast types, enums and Laravel's own cast
  classes read `NULL` as `null`; a cast that names a class, such as `DateTime`, is that
  class, as `getCastType()` keeps it; an enum that is `Castable` is cast by its
  `castUsing()`. The test suite reads `NULL` through each of them, and through every cast
  class of the installed Laravel, with Eloquent itself.
- **Fillable attributes as Eloquent keeps them:** the `$fillable` of the nearest class of
  the lineage that declares it, the nearest `#[Fillable]` attribute of Laravel 13, on the
  model, a trait or a parent, and the attributes `mergeFillable()` adds in the methods of
  the model, its traits and its parents, such as a trait's `initialize...()` method. The
  test suite requires `getFillable()` to give the same attributes.
- **Defaults as Eloquent keeps them:** the keys of the `$attributes` of the nearest class of
  the lineage that declares it, constants and spreads included. The test suite requires a
  new model to start with the same attributes.
- **Mutators as Eloquent finds them:** a `set{Name}Attribute()` method first, else a method
  that makes an `Attribute` with a setter. The test suite requires Eloquent to find a
  mutator exactly where Nexus does.
- **Timestamps as Eloquent decides them:** the `$timestamps` of the nearest class that
  declares it, the `#[WithoutTimestamps]` and `#[Table(timestamps: ...)]` attributes, and
  the `CREATED_AT` and `UPDATED_AT` constants, `null` included. The test suite requires
  Eloquent to name the same columns.
- **Dropped columns as the migrations leave them:** a column a migration drops, by
  `dropColumn()`, `Schema::dropColumns()` or a shortcut such as `dropTimestamps()`, or
  renames, and no later migration adds back.
- **Nullability as the last migration leaves it**, `change()` and `nullable(false)`
  included. The columns of `timestamps()` and `softDeletes()` are nullable, as Laravel
  creates them.
- **One finding for a shared mistake:** a finding names the accessor or the class whose
  comment declares the tag, so models that share them and a table give one finding.
- **What it cannot read is a notice**, listed under "Not checked" with the check that could
  not read it: an accessor with more than one return, or whose getter is not a closure in
  its return; a method `insteadof` or `as` picks; a cast it cannot read, a cast class whose
  `get()` decides what `NULL` reads as; casts the model changes in ways Nexus does not
  follow; a doc comment too long or too deep to parse safely; fillable attributes or
  defaults it cannot read, fillable attributes set through a mutator or a cast class, and
  the cast class of a renamed column, and a table it did not read in full; a resource read
  through a cast class of the project, or that another model the resource wraps has a
  column for. A
  model that may read, write or insert its attributes another way, because a class of the
  project overrides `getAttributeValue()`, `setAttribute()`, `save()` or another method the
  attribute goes through, or because it uses a trait or a parent from a package other than
  Laravel's own, has the columns that would be findings noted instead.
- **What the analysis cannot read is listed** under "Not read": a model file that does not
  parse, a model whose table no migration creates, a migration statement whose table or
  constraint name cannot be read from the source, that changes what no earlier migration
  created, or that runs code Nexus does not follow (raw SQL, a helper the migration class
  does not declare), and an API resource Nexus ties to no model, with the reason. The
  checks see the schema without these, so the list shows where they may have missed
  something.
- **The JSON report** has the `summary` (`models`, `resources`, `findings`, and `accepted`,
  the findings the baseline accepts), the `findings` (`check`, `subject`, `location`,
  `evidence`, `message`), the `resolved` entries of the baseline (see below) and the
  `diagnostics`, and is the same for the same project byte for byte. The `subject` names
  what a finding is about, the column and the code, without lines or wording, such as
  `books.isbn App\Models\Book::isbn()`: it stays the same when the code around it moves.
- **The GitHub report** writes GitHub Actions workflow commands, which put each finding on
  its line of the pull request as an error annotation. What the analysis could not collect
  is a warning; the columns not checked and what the analysis could not read are notices,
  and so are the resolved entries of the baseline, or errors when they fail the run. Files
  are named from the directory Nexus runs in, the root of the repository in a workflow, so
  a project in a subdirectory is placed right. The summary ends the output. GitHub shows
  at most 10 annotations of each kind for a step; the log of the step has them all.

| Argument / option | Default | Meaning |
|---|---|---|
| `path` | `.` | The Laravel project to check. |
| `--format=text\|json\|github` | `text` | Findings for a person, JSON, or GitHub annotations, on standard output. |
| `--baseline=<file>` | `check.baseline` of `nexus.json`, else `nexus-baseline.json` in the project, when it exists | The baseline of accepted findings; a file this option names must exist. A relative path is read from the current directory. |
| `--generate-baseline` | off | Write every finding to the baseline instead of reporting them. |

**Exit codes:** `0` nothing new was found, or the baseline was written; `1` a finding the
baseline does not accept was found, or with `check.fail-on-resolved` one it accepts is gone,
the directory is not a Laravel project, or its [settings](#settings) or the baseline cannot
be read or used; `2` invalid option value.
Errors go to standard error.

### Baseline

A project with findings it cannot fix at once accepts them in a baseline, so that `check`
fails only on new ones. Write it and commit it beside the code:

```
$ bin/nexus check tests/Fixtures/library --generate-baseline

 [OK] Wrote 9 findings to nexus-baseline.json: check reports only the findings it does not hold.
```

```json
{
    "version": 1,
    "findings": [
        {
            "check": "dropped-column-resource",
            "file": "app/Http/Resources/AuthorResource.php",
            "subject": "authors.joined_at App\\Http\\Resources\\AuthorResource joined_at App\\Models\\Author",
            "count": 1
        },
        ...
    ]
}
```

- **Known by what it is about, not by its line.** `check` reads `nexus-baseline.json` in
  the project when it exists, or the file `--baseline` names. A finding is accepted when
  its check, its file and its `subject` match an entry; the line and the message play no
  part, so a finding stays accepted when the code around it moves or Nexus words its
  message anew. An entry accepts `count` such findings, so another one about the same
  thing is new.
- **Only new findings fail the run.** Accepted findings are left out of the report and
  counted in its summary: `No findings in 3 models and 1 API resource besides the 9 the
  baseline accepts.`
- **Fixed findings are listed, not failed.** An accepted finding the checks no longer find,
  mostly because the code was fixed, is listed under "Resolved since the baseline" (in JSON,
  `resolved`). The baseline still accepts it, so generate the baseline again to take it out.
  With the `check.fail-on-resolved` [setting](#settings), such a finding fails the run.
- **Renaming makes findings new.** The file and the class are part of what a finding is
  about, so after renaming or moving one its findings are new and the old entries resolved:
  generate the baseline again in the same change.
- **A broken baseline stops the run.** A file Nexus cannot use, such as one with another
  `version`, a finding without a subject or more than 64 MiB, stops `check` with the reason
  instead of reporting every finding as new or hiding them. `--generate-baseline` replaces
  it. The file is written whole or not at all, and a symbolic link in its place is
  replaced, never followed.
- **Review it like code.** The baseline is part of the project, so a pull request can
  accept its own finding by adding an entry. Have changes to `nexus-baseline.json`
  reviewed, for example through a `CODEOWNERS` entry.

### Settings

A project keeps how `check` runs in `nexus.json` at its root, committed beside the code,
where it also sets its [rules](#rules). Every part is optional:

```json
{
    "check": {
        "skip-checks": ["nullable-column-property"],
        "skip-paths": ["app/Legacy", "app/Models/Archived*.php"],
        "baseline": "build/nexus-baseline.json",
        "fail-on-resolved": true
    }
}
```

| Setting | Meaning |
|---|---|
| `check.skip-checks` | The checks not to run, by the names the report gives them. |
| `check.skip-paths` | The paths whose findings, and whose columns the checks could not check, are not reported. Each is relative to the project root with `/` and names a file or a directory, where `*` stands for any part of one name and `?` for one character, as in a shell. The analysis still reads these paths: the schema and the models elsewhere depend on them. |
| `check.baseline` | The baseline, relative to the project root, instead of `nexus-baseline.json`. It must exist unless `--generate-baseline` writes it; `--baseline` wins over it. |
| `check.fail-on-resolved` | `true` fails the run when the baseline accepts a finding the checks no longer find, so that the baseline is generated again as soon as a finding in it is fixed, and only ever shrinks. Default `false`. |

- **A setting Nexus cannot use stops the run.** An unknown setting, a check that does not
  exist (the reason lists the ones that do), a path that is absolute or leads out of the
  project, or a file that is not JSON stops `check` with the reason and exit code `1`
  before anything is checked. Settings read wrong would report what the project left out,
  or hide what it did not mean to.
- **Review it like code.** A pull request can skip a check or a path in `nexus.json` as
  easily as it can extend the baseline: have changes to both reviewed.

### Check in a workflow

The `check` directory of the repository is a GitHub Action that runs
`check --format=github` on every push to a pull request: each finding is an error
annotation on its line, the summary goes to the job summary, and the job fails on the
findings the baseline does not accept, so the rules of the project decide when CI fails:

```yaml
name: Contracts

on: pull_request

permissions:
    contents: read

jobs:
    check:
        runs-on: ubuntu-latest
        steps:
            - uses: actions/checkout@v7
              with:
                  persist-credentials: false
            - uses: shivammathur/setup-php@v2
              with:
                  php-version: '8.4'
            - uses: armdevstack/nexus/check@v0.1.2
```

| Input | Default | Meaning |
|---|---|---|
| `path` | `.` | The Laravel project, relative to the repository root. Its `nexus.json` and baseline apply. |
| `php` | `php` | The PHP binary that runs Nexus. |
| `jit` | `true` | `false` runs Nexus without PHP's JIT compiler (see [Speed](#speed)). |

The check reads the source only, so the project needs no `composer install` and no
secrets, and the job needs only read access: it is safe on a pull request from a fork.
Where to start:

1. Run `nexus check --generate-baseline` and commit `nexus-baseline.json`: CI then fails
   only on new findings.
2. Turn off in `nexus.json` the checks the team does not want, and leave out the paths it
   does not mean to fix.
3. Set `check.fail-on-resolved`, so that a pull request that fixes a finding also takes it
   out of the baseline, which then only shrinks.
4. Have `nexus.json` and `nexus-baseline.json` reviewed, for example through `CODEOWNERS`.

CI of this repository runs the action on `tests/Fixtures/library`, with broken settings,
which must fail, and with its findings accepted, which must pass.

### API contract

```
bin/nexus contract [--format=text|json|openapi|typescript] [--] [<path>]
```

`contract` reads the migrations, the models and the API resources, never running project
code, and prints the JSON each API resource gives: every field its `toArray()` returns, with
the JSON the field holds around the models the resource wraps. A field the JSON may lack,
such as one under `when()` or `whenLoaded()`, ends in `?`. A variable `toArray()` sets once,
ahead of the array it builds, gives what it was set to, so after `$author =
$this->relationLoaded('author') ? $this->author : null`, the element `'name' =>
$author->name` gives the name of the author or `null`; a closure sees the variables it
imports, an arrow function those it captures, and the parameter `whenLoaded()` passes the
relation to holds it. A variable set to `$this->resource`, and to nothing else, reads the
attributes of the model as `$this` does, under a `/** @var Campaign $campaign */` tag or
without one. Where Nexus cannot tell the JSON of a field, the field is `unknown`, and the
report says why under the resource, with the line to look at:

```
$ bin/nexus contract tests/Fixtures/library


Nexus for Laravel 0.1.2
===========================

 --------- -----------------------------------------------
  Project   /path/to/nexus/tests/Fixtures/library
  Laravel   unknown
 --------- -----------------------------------------------

App\Http\Resources\AuthorResource
---------------------------------

 ----------- ---------------
  Field       JSON
 ----------- ---------------
  id          integer
  name        unknown
  joined_at   string | null
  website     unknown
 ----------- ---------------

 * app/Models/Author.php:37 App\Models\Author::name() declares no type for the value it returns, so Nexus cannot tell its JSON.
 * app/Models/Author.php:17 The project has no config/database.php, which names the connections and their drivers.

 [OK] The JSON of 1 API resource and 4 fields; 2 doubts of what Nexus cannot
      tell, listed under each resource.
```

Here `name` is `unknown` because its accessor declares no return type, and `website` because
the fixture has no `config/database.php`, which names the database whose driver decides the
JSON of a column without a cast.

The JSON of an attribute follows `Model::getAttribute()`: the return type its accessor
declares; else the cast, the cast Laravel adds for an incrementing key, the `datetime` cast
of soft deletes, or a date for a timestamp column; else the column as the driver of the
model's connection gives it, read from `config/database.php` and `.env.example`; else the
relation, an object or a list of objects whose fields Nexus does not tell; else `null`. A
nullable column adds `null`. A member of an attribute is typed by the object the attribute
holds: a format of a date, such as `$this->created_at->toIso8601String()` or
`format('Y-m-d')`, gives a string, and a part of one, such as `year` or `timestamp`, an
integer; `value` of a case of a backed enum gives the type of its values, and `name` a
string; a property of a relation to one model, such as `$this->author->name`, gives what
that attribute of the related model gives, or `null`. `count()` of a relation to many models
gives an integer, and `isEmpty()`, `isNotEmpty()` and `contains()` a boolean, as the
collection it loads is never null. A chain of collection methods on a relation to many
models gives a list while its keys stay those of a list: `pluck('name')` a list of that
attribute of each related model, `map(fn ($comment) => [...])` a list of what the closure
returns, its parameter holding each model, and `values()` a list again after `filter()`,
`sortBy()` and the like, which leave gaps in the keys and may make JSON write an object. A
call of a function of PHP, as `number_format()` or `round()`, gives the type PHP declares it
to return, with `false` or null where it may return it; one that returns an array, and a
function of Laravel or of the project, is not told. `PostStatus::Draft->value` gives the
type that backs the enum, and `->name` a string. A method of a disk, as
`Storage::disk('public')->url($path)`, gives what Laravel's filesystem returns: `url()`,
`temporaryUrl()` and `path()` a string, `size()` and `lastModified()` an integer, `exists()`
and its kin a boolean, `get()` a string or null, and `mimeType()` a string or `false`. A
date the code makes, as `Carbon::parse($day)` or `now()`, gives a string, and its members
what those of an attribute cast to a date give. A method the resource declares, as
`'address' => $this->address()`, gives the type it declares to return, or, where that is
`array` or does not tell, what its return statements give, read as `toArray()` is; what its
parameters hold is not told. Read with `?->`, or as a property, the member adds `null` where
the attribute may be null; a method called on null throws, so it adds none. A resource
inside another stays a resource, such as `resource App\Http\Resources\UserResource of {...}
| null`, and gives `null` where what it wraps is null. A resource Nexus cannot tie to a
model gives `unknown` for each attribute it reads. An object that may go without every field
may also be `[]`, as PHP writes an empty array. Conformance tests hold each of these against
what real Eloquent and `JsonResource` give, and the JSON of each column type against SQLite,
MySQL, MariaDB and PostgreSQL.

The contract is the JSON a resource resolves to: the `data` key a response wraps it in, the
`links` and `meta` of a paginated collection, and the fields of the JSON a relation loads
are not in it yet.

`--format=json` prints the same contract as one JSON document, for tools: each resource with
its `json` and its `doubts`, then every diagnostic of the analysis. In the `json` tree a
scalar is its name (`string`, `integer`, `number`, `boolean`, `null` or `unknown`); `one_of`
lists the members of a union; `list` holds what each item of a list is; an object lists its
`fields` in order, each with `name`, `json`, `optional` and `location`, and says with
`others` whether it may hold fields Nexus cannot name; and a nested resource gives its class
as `resource`, whether it is a `collection`, and what it `wraps`. The same project gives the
same JSON byte for byte, so two contracts can be compared. An excerpt:

```json
{
    "project": "/path/to/nexus/tests/Fixtures/library",
    "laravel": null,
    "resources": {
        "App\\Http\\Resources\\AuthorResource": {
            "json": {
                "fields": [
                    {
                        "name": "id",
                        "json": "integer",
                        "optional": false,
                        "location": "app/Http/Resources/AuthorResource.php:16"
                    },
                    {
                        "name": "joined_at",
                        "json": {
                            "one_of": [
                                "string",
                                "null"
                            ]
                        },
                        "optional": false,
                        "location": "app/Http/Resources/AuthorResource.php:18"
                    }
                ],
                "others": false
            },
            "doubts": [
                {
                    "location": "app/Models/Author.php:37",
                    "reason": "App\\Models\\Author::name() declares no type for the value it returns, so Nexus cannot tell its JSON."
                }
            ]
        }
    },
    "diagnostics": []
}
```

`--format=openapi` writes the contract as an OpenAPI 3.1 document, for the tools that build
API clients and documentation from one. Each resource is a schema in its `components`, named
by its class with dots for the backslashes: an object whose fields Nexus names all takes no
other (`additionalProperties: false`), a field the JSON may lack is not `required` (and an
object that may lack them all may also be an empty array), a union is a list of types or
`anyOf`, a nested resource is a `$ref` to the schema of its class, and a field Nexus cannot
tell takes any JSON and says so in its `description`. Why Nexus cannot tell more of a
resource is its `x-nexus-doubts`. The document has no `paths`, as Nexus does not tell yet
which route gives which resource, and its `info.version` is `unversioned`. The warnings of
the analysis go to standard error. A conformance test validates the JSON real resources give
against the document with a JSON Schema 2020-12 validator. An excerpt:

```json
{
    "openapi": "3.1.0",
    "info": {
        "title": "library API resources",
        "version": "unversioned",
        "description": "The JSON the API resources of the project give, read from its source by Nexus for Laravel 0.1.2."
    },
    "components": {
        "schemas": {
            "App.Http.Resources.AuthorResource": {
                "type": "object",
                "properties": {
                    "id": {
                        "type": "integer"
                    },
                    "name": {
                        "description": "Nexus for Laravel cannot tell this JSON."
                    },
                    "joined_at": {
                        "type": [
                            "string",
                            "null"
                        ]
                    }
                },
                "required": [
                    "id",
                    "name",
                    "joined_at"
                ],
                "additionalProperties": false,
                "x-nexus-doubts": [
                    {
                        "location": "app/Models/Author.php:37",
                        "reason": "App\\Models\\Author::name() declares no type for the value it returns, so Nexus cannot tell its JSON."
                    }
                ]
            }
        }
    }
}
```

`--format=typescript` writes the contract as a TypeScript module for the code of API
clients: an exported type of the JSON of each resource, named by the short name of its
class, or by the whole class with underscores where two share one, under a comment with the
class and why Nexus cannot tell more of it. An integer is a `number`, a field the JSON may
lack is optional, a nested resource is the type of its class, an object that may have fields
Nexus cannot name has a string index of `unknown`, an object that may lack every field may
also be `[]`, and a value Nexus cannot tell is `unknown`. The warnings of the analysis go to
standard error. A conformance test compiles the JSON real resources give against the module
with `tsc --strict`, TypeScript 5 and 6 alike:

```ts
// The JSON the API resources of library give, read from its source by Nexus for Laravel 0.1.2.
// Run `nexus contract --format=typescript` again rather than edit this file.

/**
 * The JSON of App\Http\Resources\AuthorResource.
 *
 * Nexus for Laravel cannot tell all of it:
 * - app/Models/Author.php:37 App\Models\Author::name() declares no type for the value it returns, so Nexus cannot tell its JSON.
 * - app/Models/Author.php:17 The project has no config/database.php, which names the connections and their drivers.
 */
export type AuthorResource = {
    id: number;
    name: unknown;
    joined_at: string | null;
    website: unknown;
};
```

**Exit codes:** `0` the contract is printed, however much of it Nexus could not tell, `1`
the directory is not a Laravel project, `2` invalid option value. Errors go to standard
error, so standard output carries only the report.

### API contract changes

```
bin/nexus contract:changes --base=<revision> [--format=text|json|github] [--] [<path>]
```

`contract:changes` reads the contract of the project as `contract` does, and the contract at
`--base`, then lists what changed in the JSON of each API resource and fails when a change
breaks a client of the contract at the base. The base is the merge base of the revision and
HEAD, the commit `impact --base` measures from, so a pull request answers only for its own
changes. Git reads the files of that commit from its objects into `.nexus/base`, where Nexus
reads them from the source only, and removes them when it ends: neither the repository nor
the work tree changes, and no project code runs. Here `AuthorResource` of the library
fixture no longer gives `website`, gives `id` only under `when()`, and gives a new `bio`:

```
$ bin/nexus contract:changes --base=main


Nexus for Laravel 0.1.2
===========================

 --------- ------------------------------
  Project   /path/to/library
  Laravel   unknown
  Base      main, at commit 99f8bf6ceae9
 --------- ------------------------------

App\Http\Resources\AuthorResource
---------------------------------

 --------- ---------------- -------- --------- ---------
  Field     Change           Breaks   Before    After
 --------- ---------------- -------- --------- ---------
  id        may be missing   yes      integer   integer
  website   removed          yes      unknown
  bio       added            no                 string
 --------- ---------------- -------- --------- ---------

 [ERROR] 3 changes to the JSON of 1 API resource since main; 2 break a client of
         the contract there.
```

A change breaks a client when the JSON after it may be JSON the contract at the base does
not allow: a resource or a field that is gone, a field that may be missing where it was
always there, or a field that may hold JSON it could not hold before, such as `null`. A
field added, a field the JSON could lack taken away, and JSON that only narrows, such as
`null` taken away, break no client that ignores the fields it does not know. A nested
resource is compared by the JSON its class gives. Where Nexus cannot tell the JSON after a
change, `Breaks` says `maybe` and the run does not fail on it. Each rule is held by a test
against samples of the JSON a change gives. A field renamed reads as one removed and one
added, and so does a resource whose class moved.

| Argument / option | Default | Meaning |
|---|---|---|
| `path` | `.` | The Laravel project, in a git repository. |
| `--base=REVISION` | | Required. The branch, tag or commit to compare the contract with, for example `main` or `origin/main`. |
| `--format=text\|json\|github` | `text` | A table for people, one JSON document for tools, or GitHub annotations. |

`--format=json` gives the `base` as its `revision` and `commit`, each change with its
`resource`, its `field` (`null` for the resource itself), its kind as `change`
(`resource-removed`, `field-removed`, `field-optional`, `type-changed`, `untold`,
`type-narrowed`, `field-added`, `optional-field-removed` or `resource-added`), whether it
`breaks` a client, the JSON `before` and `after` as the text report writes it, and its
`location`: where the code gives the field, or gave it at the base where it is gone.
`breaking` counts the changes that break a client, and `diagnostics` and `base_diagnostics`
hold what each analysis reported.

`--format=github` writes each change as an annotation on the line that gives the field: an
error where it breaks a client, a warning where Nexus cannot tell, a notice otherwise. A
field that is gone has no line in the code as it is, so its message names where the base
gave it.

**Exit codes:** `0` no change breaks a client, `1` a change breaks a client, the directory
is not a Laravel project, or the contract at the base cannot be read (git does not know the
revision, or the project was not a Laravel project there), `2` invalid option value or no
`--base`. Errors go to standard error, so standard output carries only the report.

The `contract` directory of the repository is a GitHub Action that runs `contract:changes
--format=github` on a pull request against the branch it targets, puts the summary in the
job summary, and fails the job on a change that breaks a client. The checkout must hold the
history of that branch, so the merge base can be found:

```yaml
name: API contract

on: pull_request

permissions:
    contents: read

jobs:
    contract:
        runs-on: ubuntu-latest
        steps:
            - uses: actions/checkout@v7
              with:
                  persist-credentials: false
                  fetch-depth: 0
            - uses: shivammathur/setup-php@v2
              with:
                  php-version: '8.4'
            - uses: armdevstack/nexus/contract@v0.1.2
```

| Input | Default | Meaning |
|---|---|---|
| `path` | `.` | The Laravel project, relative to the repository root. |
| `base` | the branch the pull request targets, as `origin/<branch>` | The branch, tag or commit to compare the contract with; required outside a pull request. |
| `php` | `php` | The PHP binary that runs Nexus. |
| `jit` | `true` | `false` runs Nexus without PHP's JIT compiler (see [Speed](#speed)). |

Like the check, it reads the source only, so the project needs no `composer install` and no
secrets, and the job needs only read access. CI of this repository runs the action on
`tests/Fixtures/library`, which must pass, and with a base it cannot read, which must fail.

### Graph questions

```
bin/nexus graph (--find=<text> | --kind=<kind> | --node=<node>) [options] [--] [<path>]
```

`graph` builds the graph as `analyze` does, without writing the index, and answers one
question about it. It takes the same `path`, `--format` (`text` or `json`), `--php` and
`--static` options, and:

| Option | Meaning |
|---|---|
| `--find=TEXT` | List the nodes whose id holds the text, in any case: `--find=post` finds `table:posts`, `model:App\Models\Post` and `route:GET /posts`. |
| `--kind=KIND` | Keep to nodes of one [kind](#nodes), such as `route` or `column`. Alone, it lists every node of the kind. |
| `--node=NODE` | Show one node: its attributes, where the source declares it, the edges that leave it and the edges that arrive at it, each with its confidence and the line that states it. The node is named by its id (`table:posts`) or by its name alone (`posts`, `posts.user_id`, `App\Models\Post`) when one node has it. |

```
$ bin/nexus graph tests/Fixtures/blog --node='App\Models\Post'
Nexus for Laravel 0.1.2
===========================

 ---------- -----------------------
  Node       model:App\Models\Post
  Location   app/Models/Post.php:8
  table      posts
  pivot      no
 ---------- -----------------------

From it
-------

 --------- ------------- ------------ -----------------------
  Edge      Node          Confidence   Evidence
 --------- ------------- ------------ -----------------------
  maps_to   table:posts   inferred     app/Models/Post.php:8
 --------- ------------- ------------ -----------------------

To it
-----

 ------- ---------------------------------------------------------- ------------ --------------------------------------------
  Edge    Node                                                       Confidence   Evidence
 ------- ---------------------------------------------------------- ------------ --------------------------------------------
  uses    action:App\Http\Controllers\ArchivedPostController@index   certain      app/Http/Controllers/PostController.php:19
  uses    action:App\Http\Controllers\PostController@index           certain      app/Http/Controllers/PostController.php:19
  uses    action:App\Http\Controllers\PostController@show            certain      app/Http/Controllers/PostController.php:31
  uses    action:App\Http\Controllers\PostController@store           certain      app/Http/Controllers/PostController.php:24
  uses    listener:App\Observers\PostObserver@saved                  certain      app/Observers/PostObserver.php:10
  wraps   resource:App\Http\Resources\PostResource                   inferred     app/Http/Resources/PostResource.php:8
 ------- ---------------------------------------------------------- ------------ --------------------------------------------

 [OK] model:App\Models\Post has 1 edge from it and 6 to it.
```

The edges are those of the graph, one step from the node, as [Edges](#edges) lists them:
`graph` follows no chain of them. What a change reaches through the graph and the code is
what `impact` tells. With `--format=json` a search prints `nodes`, and a node prints `node`,
`edges_from` and `edges_to`, each written as in the [JSON report](#json-report), beside the
`warnings` of the analysis.

**Exit codes:** `0` the question was answered, also when no node matches a search; `1` the
directory is not a Laravel project, or `--node` names no node, or a name several nodes
share, which the error lists by id; `2` no question, both `--node` and `--find`, or an
unknown `--kind` or `--format`.

### Rules

```
bin/nexus rules [--format=text|json|github] [--php=<binary>] [--] [<path>]
```

`rules` holds the routes of the project against rules the project sets for itself in
`nexus.json`, beside the [settings](#settings) of `check`: "a route that writes users has a
`can` middleware", "every route under `admin/` is behind `auth`". It builds the graph as
`analyze` does, without writing the index, and lists every route a rule is about that lacks
the middleware the rule requires.

```json
{
    "rules": [
        {
            "name": "user-writes-need-a-policy",
            "routes": {"writes": ["users"]},
            "require": {"any-middleware": ["can:*", "role:admin"]}
        },
        {
            "name": "admin-needs-a-login",
            "routes": {"uri": ["admin/*"]},
            "require": {"middleware": ["auth", "verified"]}
        }
    ]
}
```

A rule has a `name`, which its findings are filed under, the `routes` it is about, and what
it must `require`. A route is one the rule is about when every part of `routes` given holds
for it; a rule without `routes` is about every route.

| In `routes` | The route |
|---|---|
| `uri` | has a URI one of the patterns matches, with or without its leading slash. |
| `methods` | answers one of the HTTP methods. |
| `middleware` | has a middleware for each of the patterns. |
| `writes` | runs code that writes rows of one of the models, each named by its class or by its table: a [`writes`](#writes) edge from its action. |
| `uses` | runs code that names one of the models: a `uses` edge from its action. |

| In `require` | The route must have |
|---|---|
| `middleware` | a middleware for each of the patterns. |
| `any-middleware` | a middleware for one of the patterns. |
| `authorization` | with `true`: a `can` middleware, or code that asks whether the user may. See [Authorization](#authorization). |

A pattern is a name in which `*` stands for any text, none included, and it must match the
whole of a middleware, by its alias or by its class: `auth`, `auth:sanctum`,
`can:update,post`, `App\Http\Middleware\EnsureAdmin`. So `can:*` asks for any `can`
middleware, and `auth*` for `auth` with or without a guard. `artisan route:list` prints the
class an alias stands for, such as `Illuminate\Auth\Middleware\Authenticate:sanctum`, so
Nexus reads the aliases as the router resolves them: those Laravel gives, from the framework
in `vendor/laravel/framework`, then those of an HTTP kernel of the project, then those the
last `alias()` call of `bootstrap/app.php` gives. A middleware matches by its class and by
each alias of it, with the same parameters. When the project has no
`vendor/laravel/framework`, or gives aliases in a way Nexus cannot read, such as from a
variable, a rule that names a middleware says so in a note.

```
$ bin/nexus rules

post-writes-need-a-policy
-------------------------

 ------------- ----------------------- -------------------------------------------- ----------------------------------------------------------------------
  Route         Without                 Action                                       Because it
 ------------- ----------------------- -------------------------------------------- ----------------------------------------------------------------------
  POST /posts   the middleware can:*    app/Http/Controllers/PostController.php:22   writes App\Models\Post at app/Http/Controllers/PostController.php:24
 ------------- ----------------------- -------------------------------------------- ----------------------------------------------------------------------

 [ERROR] 1 route of 8 breaks 1 rule of 1.
```

Each violation names the action of the route and, for a rule about what the code writes or
uses, the line of the call that makes the rule about the route, with `inferred through the
code it calls` when the write is in a service, a job or a model the action calls and not in
the action itself. What keeps a rule from holding every route is a note, never silence: a
model or a table the rule names that the project does not have, and the routes whose action
is a closure or the controller of a package, of which Nexus cannot tell what they write.
`--format=json` prints the same, each violation with its `route`, `action`, `location`, what
is `missing`, and the edge it is `because` of; `--format=github` puts each violation on the
line of its action in a pull request.

A rule holds what the graph holds, so it has the limits of the graph: a write Nexus does not
follow (see [Writes](#writes)) makes no route one a `writes` rule is about, and a
`middleware` rule sees no protection a route gets in its code, which `authorization` is
there for. Rules are about routes, which the project lists itself, so `rules` takes no
`--static`.

**Exit codes:** `0` every route keeps every rule; `1` a route breaks a rule, or the
directory is not a Laravel project, its settings cannot be used, it sets no rules, or no
route was collected to hold them against; `2` an unknown `--format`.

### MCP server

```
bin/nexus mcp [--php=<binary>] [--static] [--] [<path>]
```

`mcp` is a [Model Context Protocol](https://modelcontextprotocol.io) server over standard
input and output, through which a coding agent such as Claude Code or Cursor asks Nexus
about one project instead of guessing from a text search. The agent starts it; register it
by the command that runs it, for example in the `.mcp.json` of the project:

```json
{
    "mcpServers": {
        "nexus": {
            "command": "php",
            "args": ["vendor/bin/nexus", "mcp", "."]
        }
    }
}
```

Each tool runs one command of Nexus on the project and gives its JSON report, so an agent is
told exactly what the command tells, and what a command refuses, a tool refuses in the same
words:

| Tool | Arguments | Gives |
|---|---|---|
| `nexus_impact` | `changes` (a list, as [`--of`](#a-change-not-made-yet) takes them) or `base`; `coverage` | What a change not made yet, or the changes since a revision, can affect, and the tests to run: the JSON of [`impact`](#impact-of-a-change). |
| `nexus_graph_find` | `text`, `kind` | The nodes a text finds, or every node of a kind: the JSON of [`graph --find`](#graph-questions). |
| `nexus_graph_node` | `node`, `kind` | One node with its attributes and its edges: the JSON of `graph --node`. |
| `nexus_check` | | Where models and API resources break the schema: the JSON of [`check`](#contract-checks), with the baseline and the settings of the project. |
| `nexus_contract` | | The JSON each API resource gives: the JSON of [`contract`](#api-contract). |
| `nexus_contract_changes` | `base` | What changed in that JSON since a revision, and what breaks a client: the JSON of [`contract:changes`](#api-contract-changes). |
| `nexus_rules` | | The routes that break a rule of the project: the JSON of [`rules`](#rules). |

A tool that cannot use its arguments, and a command that fails, give a result marked as an
error with the reason, which names tools and arguments rather than options of the command
line, so the agent reads and corrects it; a tool the server does not have is an error of the
protocol. Every tool analyses the project as it is at the call, so the
answer follows the edits of the agent. `--php` and `--static` apply to the tools that may
run project code, `nexus_impact` and the two of the graph, which list routes through the
project's `artisan`: start the server with `--static` for code you do not trust; `nexus_rules`
always lists the routes. The server
changes nothing in the project; `nexus_contract_changes` alone keeps the files of the
revision in `.nexus/base` while it runs.

The server speaks both generations of the protocol: a client that opens with the
`initialize` handshake, as the revisions up to 2025-11-25 do, and a client of revision
2026-07-28, whose requests carry the protocol version themselves and which asks
`server/discover` first. It offers tools only. Standard output carries the messages of the
protocol and nothing else, one a line; the server ends when its input does. The test suite
drives it with the client of the official MCP SDK, which checks every message against the
schema of the protocol. `NEXUS_JIT=1` in the environment of the server makes its tools
faster on a large project (see [Speed](#speed)).

**Exit codes:** `0` when the input ended; `1`, before it serves anything, when the directory
is not a Laravel project.

### Text report

```
$ bin/nexus analyze tests/Fixtures/blog

Nexus for Laravel 0.1.2
===========================

 --------- --------------------------------------------
  Project   /path/to/nexus/tests/Fixtures/blog
  Laravel   12.8.1
 --------- --------------------------------------------

 ----------------- -------
  Graph             Count
 ----------------- -------
  Routes            8
  Actions           6
  Jobs              1
  Listeners         2
  Model uses        14
  Model writes      4
  Models            8
  Resources         3
  Resource models   2
  Tables            14
  Columns           73
  Foreign keys      9
  Migrations        12
 ----------------- -------

Diagnostics: 0 warnings, 11 notices
-----------------------------------

 ---------- ------------ ----------------------------------------------------------------------- -------------------------------------------------------------------------------------------------------
  Severity   Source       Location                                                                Message
 ---------- ------------ ----------------------------------------------------------------------- -------------------------------------------------------------------------------------------------------
  notice     migrations   database/migrations/2024_03_01_000000_add_flags_to_posts_table.php:18   Unknown blueprint method money(); a macro or a newer Laravel feature.
  notice     migrations   database/migrations/2024_05_01_000000_rework_foreign_keys.php:32        Foreign key subscriptions_unknown_fk is dropped, but subscriptions has no foreign key with that name.
  notice     migrations   database/migrations/2024_05_02_000000_reshape_tables.php:17             The blueprint is passed to code that Nexus does not follow; the changes made there are not read.
  notice     models       app/Models/AuditLog.php:7                                               Model App\Models\AuditLog maps to table audit_logs, which no migration creates.
  ...

 [OK] Index written to .nexus/index.sqlite in 0.06 s.
```

`tests/Fixtures/blog` is the small Laravel project the test suite uses. Try Nexus on it
first. The summary counts every kind of node it collects, zero included, so it shows what
Nexus looked for; the `impact` reports leave out jobs, listeners and resources in a project
without any.

### JSON report

`--format=json` prints the project, the summary, all diagnostics, all nodes and all edges.
The same project always gives the same JSON, byte for byte, so it can be diffed and
committed. An excerpt:

```json
{
    "project": "/path/to/nexus/tests/Fixtures/blog",
    "laravel": "12.8.1",
    "summary": {
        "routes": 8,
        "actions": 6,
        "jobs": 1,
        "listeners": 2,
        "model_uses": 14,
        "model_writes": 4,
        "models": 8,
        "resources": 3,
        "resource_models": 2,
        "tables": 14,
        "columns": 73,
        "foreign_keys": 9,
        "migrations": 12
    },
    "nodes": [
        {
            "id": "route:POST /posts",
            "kind": "route",
            "label": "POST /posts",
            "attributes": {
                "name": "posts.store",
                "methods": ["POST"],
                "middleware": ["web", "auth"],
                "action": "App\\Http\\Controllers\\PostController@store"
            },
            "location": null
        },
        {
            "id": "column:posts.user_id",
            "kind": "column",
            "label": "posts.user_id",
            "attributes": { "type": "foreignId", "nullable": false },
            "location": "database/migrations/2024_01_10_000000_create_posts_table.php:13"
        },
        {
            "id": "listener:App\\Listeners\\RecordPublication@handle",
            "kind": "listener",
            "label": "App\\Listeners\\RecordPublication@handle",
            "attributes": {
                "class": "App\\Listeners\\RecordPublication",
                "method": "handle",
                "methods": ["handle"],
                "events": ["App\\Events\\PostPublished"],
                "in_project": true
            },
            "location": "app/Listeners/RecordPublication.php:10"
        }
    ],
    "edges": [
        {
            "source": "column:posts.user_id",
            "target": "column:users.id",
            "kind": "references",
            "confidence": "inferred",
            "evidence": "database/migrations/2024_01_10_000000_create_posts_table.php:13"
        },
        {
            "source": "listener:App\\Listeners\\RecordPublication@handle",
            "target": "model:App\\Models\\AuditLog",
            "kind": "uses",
            "confidence": "certain",
            "evidence": "app/Listeners/RecordPublication.php:12"
        }
    ]
}
```

### Speed

Nexus spends most of a run parsing PHP, and PHP's JIT compiler makes that about two fifths
faster: a commit of Coolify, an application of 1,200 classes, takes 6 seconds with it and 10
without. PHP turns OPcache on for the command line only as it starts, so Nexus starts PHP
again with it when the environment asks:

```
NEXUS_JIT=1 bin/nexus impact --base=main
```

The restart keeps the input, the output, the environment and the exit code, and the
`php.ini` files apply as before; settings given on the command line with `-d` are not kept,
which is why Nexus never restarts unasked. It needs OPcache and the `pcntl` extension, and
PHP keeps the JIT off beside Xdebug or PCOV: a PHP that cannot restart with it says why on
the error output, and the run goes on without the JIT. On a small project the restart costs
more than it saves, about a fifth of a second. A PHP that already runs the command line with
the JIT on, by its `php.ini`, is left as it is. The three GitHub Actions ask for the JIT by
default; their `jit` input turns it off.

## How it works

```
 project ──► class index ──► code ──────────► collectors ────────────────────► graph
             (every class    (container       1. migrations  tables, columns,     │
              in autoload)    bindings,                      foreign keys         ▼
                              facades,        2. models      models → tables    SQLite index
                              listeners of    3. routes      routes → actions   text or JSON
                              events)         4. actions     actions → models   report
                                              5. jobs        jobs → models
                                              6. listeners   listeners → models
                                              7. resources   API resources → models
```

1. **Project.** Nexus checks that the directory is a Laravel application, reads the PSR-4
   paths from `composer.json` (`autoload.psr-4`) and the Laravel version from
   `composer.lock`.
2. **Class index.** Every PHP file under those paths is parsed with
   [nikic/php-parser](https://github.com/nikic/PHP-Parser). For each class, trait, interface
   and enum Nexus keeps its parent, interfaces and traits, whether it is abstract, its
   methods with their lines, and its string property defaults. The project's own `vendor`,
   `node_modules` and `storage` are skipped; a directory of that name deeper in the project
   is read. When two files declare the same name, Nexus keeps the one composer autoloads
   (the file its PSR-4 path names) and reports the other, such as a forgotten
   `PostController_old.php`.
3. **Code.** Nexus reads what Laravel does for the code before any call is followed: the
   bindings of the service container and the facades, and the listeners of the events,
   registered and discovered. Calls are read later, when a collector first follows one into
   a method. All of it comes from the source, so `--static` reads it too.
4. **Collectors** run in order. Each one reads one area of the project and adds nodes and
   edges to the graph. A file a collector cannot read becomes a diagnostic and the collector
   moves on. When a whole area cannot be read, for example the application does not boot,
   that collector is skipped with a warning and the others still run.
5. **Graph.** Nodes and edges are kept sorted, and every edge must connect two existing
   nodes.
6. **Index and report.** The graph is written to SQLite and summarised in the terminal or
   printed as JSON.

### Migrations

Nexus reads `database/migrations/*.php` in file name order, the order Laravel runs them in,
and replays each `up()` method against an in-memory schema, the way the database would
apply it.

- **Schema calls:** `Schema::create`, `Schema::table`, `Schema::drop`,
  `Schema::dropIfExists`, `Schema::rename` and `Schema::dropColumns`, also through
  `Schema::connection(...)`, called at once or kept in a variable first (`$schema =
  Schema::connection(...); $schema->create(...)`), and the conditional
  `Schema::whenTableHasColumn`, `whenTableDoesntHaveColumn`, `whenTableHasIndex` and
  `whenTableDoesntHaveIndex`.
- **Helper methods:** when `up()` calls `$this->createAccountsTable()`, or a blueprint
  callback calls `$this->addAuditColumns($table)`, Nexus follows the call in place, as deep
  as needed, with the arguments of the call, and stops at recursion. A blueprint passed
  anywhere else (a static helper, a trait method, a closure) is reported, because the
  changes made there are not read.
- **Arguments:** positional and named arguments are both read, so
  `constrained(table: 'users', indexName: 'owner_fk')` means what it says.
- **Names known from the source:** a table or column name does not have to be a string
  literal. Nexus follows what the code says without running it: a variable assigned earlier
  in the method, a class constant (`self::TABLES`), a property default (`$this->table`,
  `self::$tables`), an array element, a string joined with `.`, a variable a closure imports
  with `use`, a helper's parameters, and `$this->method()` when the method only returns a
  value. A
  `foreach` over an array known this way runs once per entry, keys and destructuring
  (`as [$table, $column]`) included, so
  `foreach (self::TABLES as $table) { Schema::table($table, ...); }` alters each table. A
  closure assigned to a variable and passed later is read as well, and so is an element set
  on a known array (`$columns[] = 'slug'`, `$columns['slug'] = ...`). A variable changed in
  a way Nexus does not follow (`array_push()`, `sort()` and other functions that take it by
  reference, `unset()`, `++`, `extract()`) is forgotten, so a name read from it is reported
  instead of guessed.
- **Columns:** the Blueprint column types (`string`, `integer`, `foreignId`, `json`, `uuid`,
  `decimal`, `enum`, `tsvector`, spatial types and the rest; an unknown one is reported, not
  guessed, and `uuid()`, `ulid()`, `ipAddress()` and `macAddress()` without a name get
  Laravel's default one), `addColumn('type', 'name')` and `rawColumn()` (type `raw`), plus
  the shortcuts `id`, `timestamps`, `nullableTimestamps`, `timestampsTz`,
  `nullableTimestampsTz`, `datetimes`, `softDeletes`, `softDeletesTz`,
  `softDeletesDatetime`, `rememberToken`, `foreignIdFor`, `foreignUuidFor`,
  `foreignUlidFor`, and every `morphs` variant (each becomes `<name>_type` and `<name>_id`).
  Schema and Blueprint methods are matched in any case, as PHP calls them; modifiers such as
  `nullable()` are matched exactly, as Laravel reads them.
- **Modifiers:** `nullable()` and `nullable(false)`; `change()` replaces the column with its
  new definition. As in Laravel, a modifier after `constrained()` or `references()` sets the
  foreign key, not the column: `foreignId('user_id')->constrained()->nullable()` is not
  nullable.
- **Column changes:** `dropColumn` (several names or an array), `renameColumn`,
  `dropTimestamps`, `dropSoftDeletes`, `dropRememberToken`, `dropMorphs`,
  `dropConstrainedForeignId`, `dropConstrainedForeignIdFor`.
- **Table changes inside a blueprint:** `$table->rename('new_name')`, `$table->drop()` and
  `$table->dropIfExists()`. The columns an `$table->after('id', function ($table) { ... })`
  callback adds are read like the others.
- **Foreign keys:** `foreign('col')->references('id')->on('table')` and
  `->references()->on()` on a foreign id column (`foreignId`, `foreignUuid`, `foreignUlid`,
  `foreignIdFor`) are `certain`. On a foreign id column `references()` is a method, called
  in any case, whose second argument names the constraint; after `foreign()` it is an
  attribute that keeps only the column, as in Laravel. On any other column Laravel keeps
  `constrained()`, `references()` and `on()` as plain attributes and creates no key; Nexus
  reports such a column instead of recording a key the database never gets. `constrained()`
  without a table name follows Laravel's convention (`user_id` points to `users.id`) and is
  `inferred`; `constrained('table')` is `certain`. `foreignIdFor(User::class)` points at the
  model's real table and key, read the same way as in [Models](#models), and its column
  follows the model's key type: `foreignId` for an integer key, `foreignUlid` for a model
  that uses `HasUlids`, and `foreignUuid` for any other string key (`HasUuids`, `$keyType`,
  `#[Table(keyType: ...)]`). Every foreign key keeps its constraint name, explicit or the
  one Laravel generates (`posts_user_id_foreign`), so `dropForeign(['user_id'])`,
  `dropForeign('posts_user_id_foreign')` and `dropForeignIdFor(User::class)` remove exactly
  the key the database would. Dropping a key that does not exist is reported.
- **Renames keep references:** after `Schema::rename('albums', 'galleries')` or a
  `renameColumn()` on a referenced column, the foreign keys that pointed there point at the
  new name, as they do in the database. A renamed column keeps its own foreign key.
- **Index and engine calls** (`index`, `unique`, `primary`, `fullText`, `engine`, `comment`
  and similar) do not change columns and are skipped on purpose.

The result is the schema as it stands after the last migration. Each table records the
migration that created it and the migrations that altered or renamed it. Each column points
at the line that defined it last.

**Checked against a real database.** The test suite runs the migrations of a fixture shop
(`tests/Fixtures/shop`) for real, on SQLite with Laravel's own schema builder, and requires
the replayed schema to match the database exactly: the same tables, columns, column types,
nullability and foreign keys. Today that is 11 tables, 70 columns and 9 foreign keys built
through creates, renames, `change()`, dropped columns and keys, morphs, `foreignIdFor()`,
loops over constants and helper methods.

### Models

A class is a model when it is not abstract and one of its ancestors is
`Illuminate\Database\Eloquent\Model`, `Illuminate\Foundation\Auth\User`,
`Illuminate\Database\Eloquent\Relations\Pivot` or
`Illuminate\Database\Eloquent\Relations\MorphPivot`. The chain is followed through the
project's own base classes, so `Comment extends BaseModel extends Model` is found.

The table comes from:

1. a `protected $table` declared by the model, one of its traits or one of its project
   parents, mapped with `certain` confidence and pointing at the line that declares it. The
   value may be a string or a constant of the class (`self::TABLE`), joined with `.` or not.
   A value the source does not spell out, such as another class's constant, is reported,
   and the naming rule below is used instead;
2. the name in a Laravel 13 `#[Table]` attribute on the model, one of its traits or a
   parent, mapped with `certain` confidence and pointing at the attribute. It is weighed
   against `$table` as Laravel does: an attribute on the model itself wins over an
   inherited `$table`, and any other `$table` with a value wins over the attribute. A name
   the source does not spell out is reported. The attribute's `key` is the model's primary
   key unless the model declares `$primaryKey`; or
3. Eloquent's own naming rule, mapped with `inferred` confidence: the snake-case plural of
   the class name (`UserProfile` → `user_profiles`, `Person` → `people`), or the singular
   for pivot models (`PostTag` → `post_tag`). Nexus mirrors `Str::snake`,
   `Str::pluralStudly` and Laravel's pluralizer, so irregular and uncountable words match
   what Laravel does at runtime.

A model that runs a `getTable()` of the project keeps the table above with `inferred`
confidence, and a notice says the method was not run.

A model whose table no migration creates is reported as a notice. The table still appears in
the graph, marked as created by nothing.

### Routes

Routes are read from the application itself, not guessed from route files:

```
<php> artisan route:list --json --no-ansi --no-interaction
```

The command runs in a subprocess in the project's directory, using the PHP from `--php`,
with a 120 second timeout and a 64 MiB limit on its output: a command that runs longer or
prints more is stopped and reported. `--static` skips it. This sees exactly what Laravel
registers: route groups, prefixes, domains, middleware, package routes and cached routes.

- `Controller@method` actions link to an `action` node; invokable controllers link to
  `__invoke`; closures have no action. A route given a Livewire component, which Livewire
  shows as a whole page through the `__invoke()` of its `Component`, links to the
  component's `__invoke` action, whose `methods` are those Livewire runs of the page: every
  method a call on `$this` in the component may run, as it runs the lifecycle hooks, asks
  the component for what it needs, such as `rules()`, renders its view in its scope and runs
  its actions, `render()` and `mount()` first.
- Actions in the project point at the line of their method, a Livewire page at its class;
  an action a controller inherits points at the method of the parent controller that runs.
  Actions in packages are marked `in_project: false`.
- `HEAD` is dropped when `GET` is present, as `route:list` shows it.
- Notices that the project prints around the JSON while it boots are ignored, even when
  they contain brackets.
- If the application cannot boot, the route collector is skipped with a warning that
  quotes the error, and the rest of the analysis is kept.

### Actions

For every action in the project, Nexus reads the code the action runs, from its method or
from the `methods` of a Livewire page, and links the action to each Eloquent model that code
names: in static calls (`Post::query()`), `new`, `::class`, `instanceof`, `catch` and type
declarations, which covers route model binding (`show(Post $post)`).

- The method is found where PHP finds it: in the controller, a trait it uses, or the
  nearest project parent or trait of a parent that declares it. An abstract declaration is
  passed over, and `insteadof` and `as` in a `use` block pick the trait method they name.
  A trait is composed the same way from its own body and the traits it uses.
- Calls on the same object (`$this->helper()`, `self::`, `static::`, `parent::`, or the
  name of the class or a parent, as in `PostController::helper()`) run the method PHP
  would pick. In a trait method, `self::` and `parent::` mean the class the trait is used
  in, at the level of the lineage the method was found at. Models named there are
  `certain`.
- Calls on another object are followed when the code states the object's class: a typed
  property or promoted constructor parameter (`$this->tags->forPost()`), also through a
  variable that holds the property (`$tags = $this->tags`, `$customer = $order->customer`),
  a typed parameter (`store(PostPublisher $publisher)`), a variable assigned with `new`, the
  one model a query of the model or a relation of one model finds, as
  [Resources](#resources) reads relations, called on at once
  (`Post::findOrFail($id)->delete()`) or through a variable (`$post =
  Post::where(...)->first()`, `$author = $comment->author`, also when a variable holds the
  query; never a collection or a page of models), a chain of typed properties and of
  relations of one model read as properties, each the very model the relation loads
  (`$comment->post->author->notify()`), a static call on a project class or enum, an enum
  case, as in `FileStorage::Imports->path()`, or the declared return type of the method of
  the project that gives the object, called on at once
  (`$this->posts->find($id)->publish()`) or through a variable the call fills (`$post =
  $this->posts->latest()`), `self` and `static` being the class the method runs on. An
  inline `@var` tag states the class of a variable as PHPStan reads it, a name resolved as
  the code around it would be: above an assignment, in place of what the code shows of the
  value, so `$orders = $this->repository` under `/** @var OrderRepository $orders */` goes
  to that repository alone, unless the code shows the very class, as `new` does, or the tag
  names no class of the project, as a template does; above any other statement, such as a
  `foreach`, for the variable it names. An object asked of the service container by its
  class counts as that class, called at once or through a variable: `app(Billing::class)`,
  `resolve()`, `App::make()`, and `make()`, `makeWith()` or `get()` on the container of
  `app()`, a provider's `$this->app` or `Container::getInstance()`, or that container read
  as an array (`$this->app[Billing::class]`). An interface stands for every concrete project
  class and enum that implements it, also through a project interface that extends it, and
  an abstract class for every concrete project class that extends it. A name the service
  container binds stands for every class it may build, so `app('billing')` and a typed
  parameter of a class bound to a subclass are followed, while an object created with `new`
  and a class called statically are that very class, which no binding replaces: the classes
  of the project bind with `bind()`, `singleton()`, `scoped()`, their `...If()` forms,
  `instance()` and `alias()` on the container or the `App` facade, with a closure bound by
  its return type as Laravel binds it (never an intersection, `self` or `static`), and with
  a provider's `$bindings` and `$singletons`, also through a constant of its own (`$bindings
  = self::BINDINGS`), where a class listed alone in `$singletons` binds itself; a binding in
  a `foreach` over an array the source tells, as a constant or a property default of the
  provider or an array written in the loop, binds once for each entry (`foreach
  ($this->repositories as $interface => $class)`), and a binding reads a name or a class
  from such a constant or property too; a binding builds what it names, or what a closure
  returns with `new` or asks the container for, and the classes its return type declares
  when Nexus cannot read all of its returns; `self` and `static` are the class the binding
  is in, and `instance()` binds the object it is given (a path, an array or another value
  that is never an object binds nothing to follow). The `#[Bind]` and `#[BindWhen]`
  attributes of a class or an interface bind it to each class they name, whatever the
  environment or the condition, when nothing else binds it (`#[Singleton]` and `#[Scoped]`
  change only how long an object lives). A class registers the bindings and the listeners of
  the traits it uses too, `self` and `static` there being the class. A static call on a
  facade of the project goes to what its `getFacadeAccessor()` returns, also from a trait
  (`self` there being the class that uses it), unless the facade has the method itself, and
  one on a real-time facade (`Facades\App\Billing`) to the class it names. The bindings and
  the facades are read once per analysis, and a binding whose name Nexus cannot read, one of
  a name other than a class whose classes it cannot all read, a list of bindings it cannot
  read (a constant of another class), and a facade whose accessor it cannot read are noted.
  An object the code hands Laravel, created with `new`, held in a variable, or dispatched by
  its own class, leads to the methods Laravel runs for it: a job given to `dispatch()`,
  `dispatch_sync()`, the `Bus` or `Queue` facade (`chain()`, `batch()` and `bulk()` too), a
  controller's `dispatch()`, chained after another job by `chain()`, `prependToChain()` or
  `appendToChain()`, or dispatched by `SendInvoice::dispatch()` and its `...If()`,
  `...Sync()` and `withChain()` forms runs its `handle()`, or `__invoke()` without one, and
  each method the bus, the queue and its worker ask a job: `middleware()`, `failed()`,
  `displayName()`, `tries()`, `backoff()`, `retryUntil()`, `uniqueId()`, `uniqueFor()`,
  `uniqueVia()`, `debounceId()`, `debounceVia()`, `shouldFailOnTimeout()`, `messageGroup()`,
  `deduplicationId()` and `queue()`; a mail sent or queued through the `Mail` facade, also
  after `Mail::to()`, runs `build()`, `envelope()`, `content()`, `attachments()` and
  `headers()`, and the methods the queue asks a queued mail (`middleware()`, `failed()`,
  `backoff()`, `retryUntil()`, `messageGroup()`, `deduplicationId()`); a notification given
  to `notify()`, `notifyNow()` or the `Notification` facade runs `via()`, `shouldSend()`,
  `afterSending()`, `databaseType()`, `initialDatabaseReadAtValue()` and each `to...()`
  method of a channel, and, when it is queued, the methods the queue asks it (`viaQueues()`,
  `viaConnections()`, `withDelay()`, `middleware()`, `failed()`, `backoff()`, `retryUntil()`
  and the like); an event given to `event()`, `broadcast()` or the `Event` facade, or
  dispatched by `OrderShipped::dispatch()` or `broadcast()`, runs its listeners, and, when
  it should be broadcast, `broadcastWhen()`, `broadcastOn()`, `broadcastWith()`,
  `broadcastAs()` and the other methods Laravel asks an event it broadcasts
  (`broadcastQueue()`, `uniqueId()`, `middleware()`, `failed()` and the like), never a
  method of its own besides. How the object is handed over decides what runs, as it does for
  Laravel: a class that dispatches itself runs as a job unless it uses the events'
  `Dispatchable` trait or comes from outside the project, and only an event is matched
  against the listeners. What some of those methods return runs too: `handle()` of each
  middleware the `middleware()` of a job, a queued listener, a mail, a notification or a
  broadcast event returns, `send()` of each channel class a notification's `via()` names,
  and the methods that build a mail a notification's `toMail()` returns, when they are
  written there with `new` or `::class`. An event whose class Laravel or a package declares,
  such as `event(new Registered($user))`, runs the listeners the project registers for it,
  and so do the events Laravel fires as it sends: a mail runs the listeners of
  `MessageSending` and `MessageSent`, a notification those of `NotificationSending`,
  `NotificationSent`, `NotificationFailed` and `NotificationSkipped`, and those of a mail
  when it has a `toMail()`. A notification that extends Laravel's `ResetPassword` or
  `VerifyEmail` is sent as a mail, and its own `resetUrl()`, `verificationUrl()` or
  `buildMailMessage()`, which their `toMail()` calls, runs too. The listeners are those a
  provider lists in `$listen`, those registered with `listen()` on the event dispatcher,
  those a subscriber in `$subscribe` or given to `subscribe()` maps to events (the
  dispatcher being the `Event` facade, `app('events')`, `$this->app['events']`, a parameter,
  variable or property typed `Illuminate\Contracts\Events\Dispatcher`, or the `$events` a
  subscriber's `subscribe()` is given; `listen()` on another object, such as a socket
  server, registers nothing), and those Laravel discovers: in `app/Listeners`, or in the
  directories `withEvents()` names in `bootstrap/app.php`, and in those of a provider whose
  `shouldDiscoverEvents()` returns `true`, each class there Laravel can build, its
  constructor public, declared under the name Laravel guesses from the path of its file
  (`app/Listeners/SendReceipt.php` declaring `App\Listeners\SendReceipt`; a class outside
  `app` is found only where the project sets `DiscoverEvents::guessClassNamesUsing()`, and
  then each class there is taken, and noted), unless its `shouldBeDiscovered()` returns
  `false` (one Nexus cannot read is followed, and noted). The dispatcher matches the name a
  listener is registered for by case, as `get_class()` gives it, so
  `'app\events\orderShipped'` or `'\App\Events\OrderShipped'` registers for no event of the
  project. Each listener of the event, of an interface it implements and of a wildcard that
  matches its name (`App\Events\*`) runs its method, in each class the service container may
  build for it when it is named by an interface or an abstract class, `handle()` unless
  named, or `__invoke()` without it, and, when it is queued, each method the dispatcher and
  the queue ask a queued listener: `shouldQueue()`, `viaConnection()`, `viaQueue()`,
  `withDelay()`, `backoff()`, `retryUntil()`, `tries()`, `middleware()`, `failed()`,
  `uniqueId()` and the like. The listeners are read once per analysis, and a registration
  whose events Nexus cannot read (once, whatever its listeners, a spread such as
  `Event::listen(...$pairs)` included), a listener whose class it cannot read, a subscriber
  or a map of one it cannot read, a `$listen` or `$subscribe` it cannot read as a list, and
  a directory of discovery it cannot read, or whether a provider or a `bootstrap/app.php` it
  cannot parse discovers at all, are noted. Models named there are `inferred`.
- A model the code writes runs what Laravel runs for the events the write fires, as Eloquent
  fires them: `save()`, `saveOrFail()`, `push()`, `update()`, `updateOrFail()`, `touch()`,
  `increment()`, `decrement()` and their `...Each()` forms, `delete()`, `deleteOrFail()`,
  `forceDelete()`, `restore()` and `replicate()` called on a model, and `create()`,
  `forceCreate()`, `firstOrCreate()`, `createOrFirst()`, `updateOrCreate()`,
  `incrementOrCreate()` and `destroy()` called on its class, those that create a model
  called on a query of the model (`Post::where(...)->firstOrCreate()`) or on a relation that
  gives it (`$post->comments()->create()`), as [Resources](#resources) reads relations, and
  `save()`, `saveMany()`, `createMany()` and `forceCreateMany()` called on such a relation.
  A query runs no method of the model itself (`Post::where(...)->publish()` runs nothing).
  `save()` fires the events of a create and of an update alike, since the source cannot tell
  which runs. Each event runs the class the model's `$dispatchesEvents` maps it to, as an
  event, then the listeners of `eloquent.{event}: {model}`: the closures the model registers
  for the event as it boots, those the project registers for that name or a wildcard that
  matches it (`eloquent.*`), and each method of an observer of the model named after the
  event. The closures are those a call of the static method named after the event, through
  `static`, `self` or `parent`, is given in a boot method of the model: `booting()`,
  `boot()`, `booted()` and the boot method of each trait the model and its parents use
  (`bootHasSlug()` for `HasSlug`), with the methods they call on the model, as
  `parent::boot()`; the first parameter of such a closure holds the model, as in
  `static::saving(fn ($post) => $post->fillSlug())`. The observers are those `#[ObservedBy]`
  names on the model or on a parent of the project, its arguments flattened, and those
  `observe()` registers, called on the model by name or on `static`, `self` or `parent` in a
  model, where they stand for each concrete model of the project that inherits the call, as
  Laravel boots each model; only the methods an observer has are registered, as Laravel
  registers them. A write the model overrides runs the model's own method, and its
  `parent::save()` what Laravel fires. The `...Quietly()` forms and writes on a query
  (`Post::where(...)->update()`) fire no event, as in Laravel. An `#[ObservedBy]` or an
  `observe()` whose classes Nexus cannot read, and a `$dispatchesEvents` it cannot read, are
  noted. Models named there are `inferred`.
- A JSON resource the code creates runs what Laravel runs when it sends it, as the response
  of an action, inside another resource or in other JSON, such as a prop of an Inertia page.
  `new PostResource($post)` and `PostResource::make($post)` run the methods
  `ResourceResponse` runs (`toResponse()`, `with()`, `jsonOptions()` and `withResponse()`),
  `jsonSerialize()`, and those that resolve the resource: `resolve()`,
  `resolveResourceData()`, `toAttributes()` and `toArray()`, with `toId()`, `toType()`,
  `toRelationships()`, `toLinks()` and `toMeta()` for a JSON:API resource.
  `PostResource::collection($posts)` runs those that resolve each `PostResource`. A
  collection of resources of the project, such as `new PostCollection($posts)`, runs its
  own, `paginationInformation()` among them, and those that resolve the resource it wraps
  each item in: the class its own `#[Collects]` names, else the one its `$collects` names,
  else the class named after it without `Collection`, or with `Resource` in its place
  (`PostCollection` → `Post`, then `PostResource`). A resource created in a method of
  another resource, as in `'author' => new UserResource($this->author)`, is followed the
  same way, so a change in `UserResource` reaches the actions that send a post. A model
  turned into a resource is followed to the resource Laravel creates: `$post->toResource()`
  creates the one `toResource()` picks (see [Resources](#resources)), as its `make()` does,
  and `$posts->toResourceCollection()` creates the collection of resources a
  `#[UseResourceCollection]` on the model names, else wraps each item in the resource a
  `#[UseResource]` names, else creates the first collection of the project named after the
  model's resource with `Collection` added (`PostResourceCollection`, then
  `PostCollection`), else wraps each item in the resource `toResource()` would pick; given a
  resource, as in `$post->toResource(PostSummary::class)`, each creates that one, as its
  `make()` or `collection()` does. The models are those a query gives or finds, a relation
  read as a property, a variable that holds them or a parameter declared with a model, as
  for a resource created from them; a model that declares `toResource()` itself runs its
  own. The test suite holds both choices against Eloquent's. `new static()`,
  `static::make()`, a `$collects` the source does not spell out and a resource given by a
  name built at runtime are not followed.
- Calls are followed at most two objects away from the controller: controller → service →
  repository. On five large applications a third step added links but no action that had no
  model before.
- Each `uses` edge points at the nearest line that names the model, which may be in a
  service, a repository or a model.
- Each class is read once, and only the names, calls and declared types are kept, not the
  syntax tree.
- An action whose method no project class or trait declares (a package may) is reported
  with a notice.
- Only the source is read. With `--static` no routes are collected, so there are no actions
  to read.

Read this way, without routes, the controller methods of BookStack, Pixelfed, Snipe-IT,
Coolify and Firefly III name a model for 63–87% of them, in 14–44 MB of memory and under
4 seconds for the whole analysis. Many of the rest use no model (health checks, static
pages); the others reach one through code Nexus does not follow yet.

### Writes

An action, a job or a listener `writes` a model when a method it runs calls one of the
methods of Eloquent that insert, update or delete rows of the table of the model, on an
object whose class the code states: the model (`$post->save()`, `$post->update()`,
`$post->delete()`, `increment()`, `restore()`, `touch()`), its class (`Post::create()`,
`Post::insert()`, `Post::upsert()`, `Post::destroy()`), a query of it
(`Post::where(...)->update()`, `->delete()`, `->firstOrCreate()`) or a relation to it
(`$post->comments()->create()`, `->saveMany()`). The quiet variants count, and so do the
mass updates and deletes of a query, which fire no event of the model. The test suite makes
every such call on a real database and requires an insert, an update or a delete exactly
where Nexus says the call writes, and none for calls such as `find()`, `fill()` and
`replicate()`.

What is not a write of the model: `attach()`, `detach()` and `sync()` write the pivot table
of a relation; `DB::table('posts')` and raw SQL name no model; and a call on an object whose
class the code does not state is not followed, as for `uses`. A model that overrides
`save()` writes where its own code calls `parent::save()`.

### Authorization

A rule with `"require": {"authorization": true}` asks that a route check whether the user
may do what the route does, and takes either way Laravel offers. One is a `can` middleware
on the route, which `->can()`, `->middleware('can:update,post')` and a controller's
`authorizeResource()` all give it. The other is in the code the action runs, where Nexus
looks for the first of: a call of the gate by its facade (`Gate::authorize()`, `allows()`,
`denies()`, `check()`, `any()`, `none()`, `inspect()`, `allowIf()`, `denyIf()`); a call
named `authorize()` or `authorizeForUser()`, as a controller has them; a call named `can()`,
`cannot()`, `cant()` or `canAny()`, as a user has them, or `allows()`, `denies()` or
`inspect()`, as a gate the code was given has them; and a form request the action takes
whose `authorize()` does more than return true. The action node keeps the line as
`authorizes`.

The calls are told by their names, whatever they are made on, in the action and in the
methods of the project it reaches: Nexus does not check that the ability is the right one,
nor that a refusal stops the request, so `authorizes` says that the code asks, not that it
asks well. A method of the project that happens to be named `can()` counts. Authentication
is no authorization: `Auth::check()` and the `auth` middleware say who the user is, not what
they may do. What Nexus cannot see is said, not guessed: a route whose action is a closure
or the controller of a package may ask in code Nexus does not read, so it breaks no
`authorization` rule, and a note counts such routes.

### Jobs and listeners

The queue and the event dispatcher run code that no route shows. Nexus adds a node for each
job and each listener of the project and links it to the models its code names, as it links
an action: `certain` in the methods Laravel runs on it, `inferred` in what they call.

- **Jobs.** A job is a concrete class of the project with `handle()` or `__invoke()` that
  implements `ShouldQueue` or `ShouldQueueAfterCommit`, or uses one of the traits that let
  the bus dispatch or queue it: `Illuminate\Foundation\Bus\Dispatchable`,
  `Illuminate\Foundation\Queue\Queueable` (which `make:job` adds) or
  `Illuminate\Bus\Queueable`. A mail and a notification are queued on their own terms and
  are not jobs, and a queued listener is a listener. The node lists the methods the bus, the
  queue and its worker run that the class has, such as `failed()`, `middleware()` and
  `backoff()`, and points at the class.
- **Listeners.** A listener is a method of a class of the project that the dispatcher runs
  when one of its `events` fires: registered in `$listen`, with `Event::listen()` or by a
  subscriber, or discovered in `app/Listeners` and the directories the application or a
  provider names, as [Actions](#actions) tells in full. It is named by the class the project
  declares; one named by an interface or an abstract class is each class the service
  container may build for it. The node lists the method that handles the event and, for a
  queued listener, those the queue asks it, and points at that method.
- **Observers.** Each method of an observer of a model that Laravel runs is a listener of
  the event it is named after, `eloquent.created: App\Models\Post` for `created()` of an
  observer of `Post`, as [Actions](#actions) tells. The node lists the event for each model
  the observer is registered for.
- **Left out, and said so.** A closure listener and the listeners of packages are left out,
  as the [Known limitations](#known-limitations) say. A listener whose class has neither its
  method nor `__invoke()`, or may take it from a trait or a parent outside the project, and
  one the container builds no class of the project for, are noted under `listeners`.

Both run after the actions, and an impact run follows jobs and listeners as it follows
actions: a change reaches the jobs and the listeners that run it, and through them the
actions and routes that dispatch them.

### Resources

Nexus finds every concrete `JsonResource` of the project, a `JsonApiResource` included, a
collection of resources (`ResourceCollection`) and an abstract base resource left out, and
links it to each model it is given:

- **The resource a model's `toResource()` picks.** The class a `#[UseResource]` on the model
  names is `certain`; the name Laravel's own rule gives, `App\Http\Resources\PostResource`
  or `App\Http\Resources\Post` for `App\Models\Post`, is `inferred`. The test suite holds
  the rule against Eloquent's `guessResourceName()`.
- **A `@mixin` tag of the resource** naming a model, through the imports of its file:
  `certain`.
- **A place that creates the resource**, `new PostResource(...)`, `PostResource::make(...)`
  or `PostResource::collection(...)`, or `$post->toResource(PostResource::class)` and
  `$posts->toResourceCollection(PostResource::class)`, which create it of what they are
  called on, in a project class or trait or a routes file, from a query that starts at a
  model and runs (`Post::where(...)->paginate()`), or at a relation of one model
  (`$post->comments()->latest()->get()`), from a relation of one model read as a property
  (`$post->comments`, `$comment->author`), from a variable every value of which is such a
  query, including one built in steps (`$query = $query->where(...)`), or from a parameter
  declared with a model, as route model binding gives it: `certain`, at the first such
  place. A relation is a method of the model, of a trait it uses or of a parent, made of one
  return statement that starts with Eloquent's relation method on the model and names the
  related model with `::class` or as a string
  (`return $this->hasMany(Comment::class)->latest();`); `morphTo()`, which gives a model of
  any class, is not read. This holds when the resource's constructors, its own and its
  parents', pass what they are given on to `parent::__construct()` as it is; a constructor
  that wraps something else, such as `parent::__construct($post->latestRevision)`, ties the
  resource to nothing this way.

A query that leaves the model (`toBase()`, `pluck()`, `map()`) gives no model, and neither
do a static method the model declares itself, a property that is no relation, or the value
of another call. A place that creates the resource from something Nexus cannot read is
counted in the resource's `unread_creations`, and a resource with no model at all is
reported with a notice that says why: such a resource often wraps an array.

An impact run follows resources as it follows actions, jobs and listeners, since Laravel
runs a resource's code itself as it sends it: a change reaches the resource when the methods
Laravel runs on it, `toArray()` first (its `methods` in the graph), run changed code, read a
changed config value or render a changed view, and a changed model reaches the resources
that wrap it, `inferred`. The actions that send the resource are reached through their own
call graphs, which follow it to the same methods, as [Actions](#actions) tells.

Of the five applications below, only Pixelfed uses API resources. None of its 15 is named
after its model the way Laravel's rule expects and one has a `@mixin` tag, yet Nexus links
all 15 to their models: each from a place that creates it, most of them in the traits its
admin controller is split into, one through an import alias
(`use App\Http\Resources\StoryView as StoryViewResource`).

### Impact

1. **Changes.** `git diff --merge-base <base>` without context lines, plus the files git
   does not track yet. Paths are relative to the project, so a project inside a larger
   repository sees only its own files.
2. **Comparing.** Each changed PHP file is rebuilt as it was before the change, from the
   current file and the lines each hunk replaced, and both versions are compared by what
   their code does: every class, trait, interface and enum is printed member by member with
   names resolved and without comments, layout, or the order of methods, constants and
   traits; properties and enum cases keep their order, which `json_encode()`, `toArray()`
   and `cases()` follow. A file whose code does the same (edited comments, reformatting,
   reordered methods, unused imports) is listed as cosmetic. A method counts when it was
   added or its code changed. The body counts when the declaration (including a parent that
   a changed import now names), a property, a constant, an enum case, a trait or the
   constructor changed (the constructor sets up every object of the class), when a method
   without a body changed (an abstract method or one of an interface runs nothing, and its
   signature binds every class that implements it), when a method was removed, or when code
   outside the classes changed, such as `declare(strict_types=1)`. Changed lines only show
   where: each change
   points at its first changed line of code. A moved file counts as new where it is now,
   even with the same content, because a migration then runs in another order and a class
   may no longer autoload. A file git compares as binary has no lines to compare, so each
   of its classes counts as changed in its body. A file in `routes/` is compared by the
   routes it registers, read from its code as the router would register them, never run:
   each `Route::` statement that routes to a controller method (an HTTP verb, `match()`,
   `fallback()`, `resource()`, `apiResource()`, `resources()` and `apiResources()`, with a
   callable array, an invokable controller, a `Controller@method` string or a `uses` entry,
   and the namespace and controller of the groups around it), with the code of each route
   and of the group attributes around it, such as a prefix or middleware. A file in
   `config/` is compared by the values the array it returns sets, each at the key Laravel
   reads it by (`config/app.php` sets `app.timezone`, `config/services/mail.php` sets
   `services.mail.from`); an array with written keys is followed into its values, and any
   other value, a list among them, is one value. A view in `resources/views` is compared by
   the text it writes: a Blade view without its comments, as Blade compiles them (those in
   `@verbatim` and `@php` blocks stay), and, in a view that writes HTML, each run of
   whitespace outside `<pre>`, `<textarea>`, `<script>`, `<style>` and its PHP as one space,
   as a browser shows it. A
   view with no HTML tag, or one that uses a mail component, is a text or markdown mail,
   whose whitespace shapes what it shows, and keeps all of it.
3. **Placing.** Methods and bodies belong to the project classes, traits, interfaces and
   enums Nexus indexed. A changed migration file maps to its migration node. A changed route
   file maps to the actions whose routes it adds, removes or changes, when the routes of the
   project list each of those actions and the change is all in such routes; a change to any
   other statement (a closure, view or redirect route, a group that loads another file, a
   condition) or to the order of the routes leaves the file not traced. A changed config
   file maps to the values it adds, removes or sets by other code; a change to code besides
   its values, such as a variable they use, or a version Nexus cannot read, changes the
   whole file, as if every value in it changed. A changed view maps to the view, by the name
   Laravel renders it by (`resources/views/posts/index.blade.php` is `posts.index`, a
   package view the project overrides in `resources/views/vendor/pagination` is
   `pagination::...`, and a mail component in `vendor/mail/html` or `vendor/mail/text` is
   `mail::...`). Anything else (tests, deleted files, the old path of a moved file, a file
   beside the views that is not one, and a file a class, trait, interface or enum was
   removed from) is listed as not traced. So is a file whose change may change what the
   project registers with Laravel, besides the methods and bodies placed in it: a change in
   a service provider or a trait one uses, in the `getFacadeAccessor()` of a facade, in the
   `subscribe()` of an event subscriber, or in the body of a class or an interface the
   attributes of the container bind (`#[Bind]`, `#[Singleton]` and the like), since what it
   registers runs elsewhere and Nexus does not follow it.
4. **Following.** A changed method reaches every action whose call graph reaches it (the
   same graph as the actions collector, two objects deep), a method of a trait or an enum
   included. A change in a class body reaches every action that runs a method on that class
   or a subclass, or whose code names it, as `new` and class constants do, and every model
   that inherits it, because subclasses inherit properties such as `$casts`. A change in the
   body of a trait reaches what a change in each class that uses it would, one in an
   interface what a change in each class that implements it would and every action whose
   code names the interface, and one in an enum every action whose code names the enum, as
   its cases do. A changed method of a parent model, or of a trait or interface it takes
   members from, reaches the models PHP runs it for: those that inherit it without
   overriding it, as `insteadof` and `as` decide too, such as `casts()`, `booted()` or a
   trait's `bootHasSlug()`. A change in an enum or a cast class that a model's casts name,
   as in `'status' => OrderStatus::class` or `AsEnumCollection::class . ':' . Tag::class`,
   or in what it takes members from, reaches that model, because Eloquent runs the cast
   whenever the attribute is read or written; the class given to a factory, as in
   `AsEnumCollection::of(Tag::class)`, is not read. When Nexus cannot read every cast of a
   model, it notes the cast it cannot read, and a change in any enum or cast class of the
   project reaches the model. The casts of every model are read once per run. Laravel runs
   some code around an action that no call in the action shows, so a change there reaches
   the action too: the controller's `middleware()`, `getMiddleware()` and `callAction()`,
   and every method of a form request the action takes (`authorize()`, `rules()`,
   `prepareForValidation()` and the rest). A changed model reaches every action that uses
   it, a changed migration the tables it creates or alters, a table the models that map to
   it, and an action its routes. A changed route reaches its action and the routes of that
   action, all `certain`. A changed config value reaches every action whose call graph
   reaches a method that reads it, through `config('app.name')`, the `Config` facade or the
   repository `config()` and `app('config')` return; a read of a key that holds the value,
   such as `config('mail')` for `mail.from`, counts too. A key built at runtime counts by
   the text it starts with, as in `"services.{$name}"`, `'services.' . $name` or
   `sprintf('services.%s', $name)`; a key with no written start reads any value, and is
   noted. The methods that read config are read once per run, only when a config value
   changed. A changed view reaches every action whose call graph reaches a method that
   renders it, or renders a view that renders it in turn: through `view()`, `View::make()`
   and the factory, a response's `view()`, a mail `Content`, the `view()`, `markdown()` and
   `text()` of a mailable or a mail message, and the `layout()` or `extends()` a rendered
   view is given, as Livewire takes them, after other calls on it too; a view renders the
   views of its `@extends`, `@include` (each kind), `@each`, `@component` and
   `@componentFirst`, the anonymous view or what the class of each `<x-...>` component
   renders, as Blade finds them (in the directories a class of the project registers with
   `Blade::anonymousComponentPath()`, or the same method of the Blade compiler, too, written
   with `__DIR__`, `resource_path()`, `base_path()` or `app_path()`), what the class a
   `@component` names renders, and what each Livewire component it embeds renders (its
   `render()`, or `livewire.<name>` without one); a string a component's `render()` returns
   is the view it names, when the project has one and the component is not Livewire's, or
   else Blade, whose references are read as a view's are, and the views the PHP of its
   `@php` blocks, `@php(...)` and echoes renders; a `@php` block holds no directive or tag,
   as Blade compiles none there, and the arguments of a directive end where their PHP
   balances, as Blade ends them, so a parenthesis in a string or a comment does not end
   them. A name built at runtime counts by the text it starts with, as with config, and each
   choice of a condition, `??` or `match` counts. A name with no written start renders any
   view, as do `<x-dynamic-component>`, `<livewire:dynamic-component>` and `<livewire:is>`,
   whose component an attribute names at runtime; each is noted, as is a component Nexus
   cannot find in the project, a component class whose `render()` Nexus cannot read, a
   directive, `@php` block or echo whose PHP it cannot read, and a registered directory it
   cannot read or that lies outside `resources/views`; so is a changed view that no method
   Nexus reads renders, itself or through other views, whose change then reaches no action.
   Code a component runs as a view renders it reaches every action whose call graph reaches
   a method that renders a view that uses the component, as a change of that view does,
   `inferred`. Blade builds the class of a component through the service container, then
   runs its `shouldRender()` and `render()`, and its `data()` hands the template each public
   method to call, so a change counts in a public method of the class, its own or one its
   traits or parents in the project give. Livewire runs the lifecycle hooks of its
   component, such as `mount()` and `render()`, and renders its view in the scope of the
   component, where the template may call any method, so a change counts in every method a
   call on `$this` in the class may run: its own and its traits', whatever their visibility,
   and its parents' that are not private to them. Either way a change counts in a method
   those reach too, and in the body of a class they run on or name, a model among them. A
   component class is a concrete class that extends Laravel's `Component` or Livewire's,
   itself or through a parent of the project. A route to a Livewire component, which
   Livewire shows as a whole page, is an action that runs those same methods of the
   component (see [Routes](#routes)), so a change in them reaches the route as a change in a
   controller method does, `certain` in the component itself. Code the PHP of a view calls
   reaches the actions that render the view the same way, `inferred`: the calls of its
   echoes, `@php` blocks, directive arguments and the attributes its tags bind
   (`:href="$post->url()"`). A view does not say the class of the object it calls a method
   on, so a call on an object counts in the public method of the name that is not static of
   each concrete class and enum of the project that has one, unless a Laravel collection has
   a method of the name (`count()`, `isEmpty()`, `first()`): collections are the objects
   views call methods on most, so such a call is taken for a call on a collection. A static
   call counts in the method of the class it names in full. A call on what Laravel gives
   every view (`$errors`, `$loop`, `$attributes`, `$slot`) or on one of its own objects a
   helper returns (`auth()`, `now()`, `request()` with no arguments) runs no code of the
   project and is left out, and so is one on `$this` or `$component`, whose code the
   component is followed for. The views and the methods that render them are read once per
   run, only when a view changed, or code a component or a view runs; what the views call is
   read once per run with code changes. Jobs, listeners and resources are followed as
   actions are: a changed method, class body, config value or view reaches every job,
   listener and resource whose call graph reaches it from the methods Laravel calls on it
   (those its `methods` list in the graph: for a resource those that resolve it, first
   `toArray()`, then those of its response), a changed model every job and listener that
   uses it and every resource that wraps it. The code Laravel runs around an action, its
   middleware and form requests, is the action's only.
5. **Confidence.** A path is as confident as its weakest step. Only an action whose own
   method changed, whose routes changed, whose own method reads a written config key that
   holds a changed value (`config('mail')` holds `mail.from`), or whose own method names a
   changed view and no other is `certain`, and so is a job, a listener or a resource alike,
   through a method Laravel calls on it; anything reached through a service, a model or a
   table is `inferred`, because the change may not alter what that action does. Each node
   keeps its most confident path, and the shortest among equals.
6. **Tests.** With `--coverage`, the coverage report maps each method and file to the tests
   that ran it. Methods are matched by name, not line, so a report a few commits older than
   the code still fits. A test is selected when:
   - its own file changed (`certain`);
   - it ran a changed method, migration or other PHP file, such as a routes file Nexus
     cannot place (`observed`);
   - it ran the action of a changed route (`observed`). The route file runs with nearly
     every test, so a change Nexus places selects by the actions it changes, not by the
     file;
   - it ran a method that reads a changed config value (`observed`; `inferred` for a key
     built at runtime, or for a key inside a whole file that changed, whose value may stay
     the same). A value no method of the project reads, such as one only a view reads,
     selects the tests that ran its file;
   - it ran a method that renders a changed view (`observed`; `inferred` through another
     view, for a name built at runtime, or for one of the views a condition chooses from).
     A view no method of the project renders, such as an error page, is listed as not
     covered;
   - it ran the class of a method added since the report, or of a changed class body, or a
     class that takes members from either: a subclass, a class that uses a changed trait,
     or one that implements a changed interface (`inferred`);
   - it ran an action, a job, a listener or a resource the change reaches in the graph
     (`inferred`): the method that handles it, the `render()` of a Livewire page, the
     `toArray()` of a resource. This finds the tests of a changed model property, which
     runs no line of its own.

   Each test keeps its most confident reason. A changed test file the report lists no test
   of, such as a new one, is selected whole; a deleted one selects nothing. A changed file
   that every test can depend on, an abstract test class among them, selects every test. A
   changed class body counts as run when a test ran the class, a class that takes members
   from it, or an action, a job, a listener or a resource that change alone reaches. An
   interface has no line a test runs, so a change in one is never listed as not covered:
   the tests of the classes that implement it stand for it.

## The graph

### Nodes

| Kind | Id format | Example | Attributes |
|---|---|---|---|
| `route` | `route:<METHODS> <domain>/<uri>` | `route:GET /posts/{post}` | `name`, `methods`, `middleware`, `action` |
| `action` | `action:<class>@<method>` | `action:App\Http\Controllers\PostController@show` | `class`, `method` (`__invoke` for a Livewire page), `methods` (for a Livewire page only: those Livewire runs of it, `render()` and `mount()` first), `in_project`, `authorizes` (the first line where its code asks whether the user may, or `null`: see [Authorization](#authorization)) |
| `job` | `job:<class>` | `job:App\Jobs\SendInvoice` | `class`, `method` (`handle` or `__invoke`), `methods` (those the queue runs that the class has: `handle` or `__invoke`, `middleware`, `failed`), `in_project` |
| `listener` | `listener:<class>@<method>` | `listener:App\Listeners\SendReceipt@handle` | `class`, `method`, `methods` (those Laravel runs that the class has: the method, and `shouldQueue`, `middleware` and `failed` for a queued listener), `events`, `in_project` |
| `model` | `model:<class>` | `model:App\Models\Post` | `table`, `pivot` |
| `resource` | `resource:<class>` | `resource:App\Http\Resources\PostResource` | `unread_creations` (places that create it from something Nexus cannot read), `shaped_creation` (the first place that creates it from a query that picks or adds columns of its own, such as `withCount()`, or `null`) |
| `table` | `table:<name>` | `table:posts` | `created_by` (migration or `null`), `unread` (the first line that may change the table in a way Nexus could not read, while the table exists, or `null`) |
| `column` | `column:<table>.<column>` | `column:posts.user_id` | `name`, `type` (Blueprint method), `nullable`, `unread` (the first line after its definition that may change the table in a way Nexus could not read, or `null`) |
| `dropped_column` | `dropped_column:<table>.<column>` | `dropped_column:posts.summary` | `name`, `renamed_to` (the new name, or `null` when dropped), `unread` (the first line after it went that may change the table in a way Nexus could not read, or `null`) |
| `migration` | `migration:<file name>` | `migration:2024_01_10_000000_create_posts_table` | |

Which classes are jobs and which methods are listeners, and what Nexus leaves out of them,
is in [Jobs and listeners](#jobs-and-listeners).

A route with a domain keeps it in its id: `route:GET admin.blog.test/posts`. Nodes carry a
`location` (file and line, relative to the project root) when the source is known; for a
dropped column, the line that dropped or renamed it.

### Edges

| Kind | From → to | Meaning |
|---|---|---|
| `routes_to` | route → action | The route is handled by this controller method. |
| `maps_to` | model → table | The model reads and writes this table. |
| `wraps` | resource → model | The API resource is given instances of this model: `certain` from a `#[UseResource]` on the model, a `@mixin` tag or a place that creates it from the model, `inferred` from Laravel's naming rule. |
| `has_column` | table → column | The table has this column. |
| `had_column` | table → dropped column | A migration dropped this column, or renamed it, and no later one added it back. |
| `creates` | migration → table | This migration created the table. |
| `alters` | migration → table | This migration changed the table later. |
| `references` | column → column | Foreign key. |
| `uses` | action, job or listener → model | The code it runs names this model: `certain` in the methods Laravel calls, the controller method of an action or those of a job or a listener, `inferred` in a service, repository or model they call. |
| `writes` | action, job or listener → model | The code it runs writes rows of the table of this model, with the line of the first call that does: `save()`, `update()`, `delete()`, `create()` and their kin on the model, its class, a query of it or a relation to it, quiet variants and mass updates included. `certain` and `inferred` as for `uses`. See [Writes](#writes). |

### Confidence

| Value | Meaning |
|---|---|
| `certain` | The code states the relation literally. |
| `inferred` | The relation follows a Laravel convention that the code relies on, or is reached through calls to other objects. |
| `observed` | Seen at runtime: a coverage report shows a test running the code. |

Every edge can carry `evidence`: the file and line that justify it.

## The index

`analyze` writes `<project>/.nexus/index.sqlite`, or the path given in `--index`. Each run
writes a new index next to the old one and then moves it into place, so a failed run keeps
the previous index. Nothing else in the project is touched.

```sql
CREATE TABLE meta  (key TEXT PRIMARY KEY, value TEXT NOT NULL);
CREATE TABLE nodes (id TEXT PRIMARY KEY, kind TEXT NOT NULL, label TEXT NOT NULL,
                    attributes TEXT NOT NULL, file TEXT, line INTEGER);
CREATE TABLE edges (source TEXT NOT NULL, target TEXT NOT NULL, kind TEXT NOT NULL,
                    confidence TEXT NOT NULL, file TEXT, line INTEGER,
                    PRIMARY KEY (source, kind, target));
```

`attributes` is a JSON object. `meta` holds `schema_version`, `nexus_version`,
`project_root` and `laravel_version`.

The index is plain SQLite, so you can ask it questions directly:

```bash
# columns of a table, with type and nullability
sqlite3 .nexus/index.sqlite "
  SELECT n.label, json_extract(n.attributes, '$.type') AS type,
         json_extract(n.attributes, '$.nullable') AS nullable
  FROM edges e JOIN nodes n ON n.id = e.target
  WHERE e.source = 'table:posts' AND e.kind = 'has_column';"

# every foreign key that points at users.id, with the line that declares it
sqlite3 .nexus/index.sqlite "
  SELECT source, confidence, file || ':' || line
  FROM edges WHERE kind = 'references' AND target = 'column:users.id';"

# routes behind the auth middleware
sqlite3 .nexus/index.sqlite "
  SELECT n.label, json_extract(n.attributes, '$.name')
  FROM nodes n, json_each(n.attributes, '$.middleware') m
  WHERE n.kind = 'route' AND m.value = 'auth';"

# models whose table is a convention, not an explicit $table
sqlite3 .nexus/index.sqlite "
  SELECT source, target FROM edges WHERE kind = 'maps_to' AND confidence = 'inferred';"
```

## Diagnostics

Nexus never hides what it skipped. Every diagnostic has a severity, a source (`classes`,
`container`, `events`, `migrations`, `models`, `routes`, `actions`, `jobs`, `listeners` or
`resources`; for `impact`, also `casts`, `config`, `views`, and `coverage` for the report
that `impact --coverage` reads), a message and, when known, a location. Reports list
warnings first, then each source by file and line.

| Severity | Meaning |
|---|---|
| `warning` | A whole collector could not run, for example artisan failed to boot. |
| `notice` | One construct was skipped: a file with a syntax error, a column name computed at runtime, an unknown Blueprint macro, a table altered but never created, a model without a table. |

Diagnostics are part of the result, not failures: `analyze` still exits with `0`. Treat
them as a map of where the graph may be incomplete.

## Safety and privacy

- **Local only.** Nexus itself makes no network requests and sends your code nowhere.
- **Reads only the project.** Files are read only when they are inside the project directory
  once every symbolic link is resolved. An autoload directory such as `../shared/src`, or a
  link to a file elsewhere, is reported and skipped, so a project cannot make Nexus read the
  rest of your disk; a directory Laravel is told to discover listeners in above the project
  (`../shared/Listeners`) is noted and not searched. A link to a directory is not followed
  and a directory that cannot be read is skipped; both are reported. Classes are located by
  the real path of their file, the path git uses, however composer.json writes it.
  `nexus.json` is read only as a regular file of at most 1 MiB inside the project, and the
  baseline only as a regular file of at most 64 MiB, so neither can block or fill the
  memory.
- **Writes only into `.nexus`, and the baseline when asked.** Nexus itself never changes
  project files or the database. It writes the index and the coverage report into a real
  `.nexus/` directory inside the project, and `contract:changes` the files of the base
  commit into `.nexus/base`, which it removes when it ends, with `.nexus` itself where the
  run made it. If `.nexus` is a symbolic link, the command stops instead of writing wherever
  it points. `check --generate-baseline` writes `nexus-baseline.json`, or the file
  `--baseline` names, replacing a symbolic link there instead of following it. A
  `check.baseline` setting in a directory linked out of the project is refused, so a
  checked-out project cannot make Nexus write over a file elsewhere.
- **Prints project text safely.** Table names, file names and error output come from the
  project. The text report shows terminal control characters as symbols (`␛` for escape)
  instead of sending them to your terminal, and the JSON report escapes them, DEL and the C1
  controls (`\u009b`) included. The text reports of `check`, `contract` and
  `contract:changes` print each name and message on one line, a line feed shown as `␤`, so
  project text cannot pass for a line of the report. The Markdown report writes project text
  as code, so a pull request comment shows it as it is: no links, images, HTML or mentions.
  The TypeScript contract keeps project text on one line inside its comments, `*/` escaped,
  and quotes a field whose name is no identifier, so a name cannot end a comment or add
  code. The GitHub report encodes line breaks, `%`, and in a property `:` and `,`, as the
  runner reads them, so project text stays inside its annotation and cannot start a workflow
  command of its own. The characters that reorder text on screen (U+202E and the other
  bidirectional controls) are shown as `�` in text, Markdown and GitHub annotations and
  escaped in JSON, so a name cannot read as another.
- **Survives hostile source.** A file nested tens of thousands of levels deep, such as one
  expression joining 100,000 strings, would make PHP crash while freeing its syntax tree.
  A file that nests more than 5,000 levels is reported and not read, and the tree of such
  a file, or of one that fails to parse, is freed one node at a time. Real code stays in
  the hundreds. A doc comment longer than 64 KiB, or nesting brackets more than 64 levels
  deep, is not parsed. Values are followed for a fixed number of steps, strings built from
  constants stop at 64 KiB, and one reading of a model's casts opens at most 64 arrays, so
  a constant that names or spreads itself ends in a notice, not a hang.
- **Runs your code only to list routes, and to run your tests when you ask.** Route
  discovery runs `php artisan route:list`, which boots your application and its service
  providers with your environment variables, exactly as running artisan yourself does.
  `nexus coverage` runs your test suite, which does whatever your tests do, as running them
  yourself does. Everything else is read from source without executing it. With `--static`,
  `analyze` and `impact` run no project code at all, and `check`, `contract` and
  `contract:changes` never do: use them for any project you would not run artisan on, such
  as a pull request from a fork.
- **Runs git with care.** `impact` runs `git diff` and `git ls-files` in the project, and
  `contract:changes` runs `git merge-base`, `git ls-tree` and `git cat-file`, which read the
  base from git's objects and change nothing. A base revision that starts with `-` is
  refused, so it cannot pass git an option, and git runs without external diff drivers, text
  conversion or the file system monitor, and without the variables a git hook sets
  (`GIT_DIR`, `GIT_INDEX_FILE` and the rest), so it always reads the project's own
  repository. Git still reads the repository's own `.git/config`, which can define clean
  filters that run while files on disk are compared. In a repository you cloned that file is
  yours; do not run `impact` on a project that came as an archive with its `.git` directory.
  `contract:changes` writes only the regular files of the base commit, never a symbolic
  link, and refuses a path in a commit that would lead out of `.nexus/base`, which only a
  crafted repository holds.
- **Reads coverage reports as data.** `--coverage` parses XML without loading external
  entities or DTDs and without network access, and reads only regular files inside the
  report directory, whatever paths the report names: a path is never decoded as a URI.
  Pest test names are read from the test files by parsing them, never by running them.

## Accuracy

`impact` is measured, not assumed. The [backtest](benchmark/README.md) replays the git
history of open-source Laravel applications without running their code. On each commit it
runs `impact` against the commit's parent and checks the methods and class bodies Nexus
found changed against an oracle written apart from Nexus, which compares the syntax trees of
both versions of each file as git stores them.

The last run ([benchmark/RESULTS.md](benchmark/RESULTS.md)) replayed the newest 100 commits
that change a PHP file in each of BookStack, Firefly III, Pixelfed, Snipe-IT and Coolify,
500 in all:

- Nexus and the oracle found the same 3,014 changed methods and 1,302 changed class bodies:
  nothing that only one of them found, and no commit that failed.
- 0% to 28.6% of the changed PHP files of a project changed only comments, layout or
  imports, and were left out.
- A commit reaches a median of 1 to 8 actions, and 19 to 233 at the 90th percentile, of the
  335 to 775 actions of a project.
- Analysis and impact together take a median of 0.8 to 5.8 seconds per commit on an Apple
  M4 with PHP's JIT on (see [Speed](#speed)), in at most 147 MB of memory.

What it does not show:

- Agreement proves that Nexus applies its definition of a change correctly, not that the
  definition is the right one, and not that every action Nexus reports really behaves
  differently.
- 1,178 changed PHP files could not be traced: 723 tests, 356 translations, 10 route and
  config files Nexus could not place on an action, such as a route to a closure, and 89
  others (helper files and other code outside classes, traits, interfaces and enums, and
  deleted files). Every changed Blade view was placed.
- Public controller methods stand in for routes, because listing routes runs the project, so
  the action counts differ from those `nexus impact` reports with routes.

The tests to run are measured by the [test backtest](benchmark/README.md#the-test-backtest),
which runs the tests of a project before each commit and again on the code the commit left,
with the tests as they were, and checks that the command `impact` prints runs each test the
change broke. It runs the project's code, so its numbers come from runs on projects set up
for their tests; none are published yet.

## Known limitations

Most of these are reported as a diagnostic where they apply, so you can see their effect on
your project. What Nexus cannot see in the code at all goes without one, and the item says
so.

- Names that only exist at runtime cannot be read in the graph: values from `config()` or
  `env()`, properties set in a constructor, methods that do more than return a value,
  `sprintf()`, and loops over such values.
- Code inside `if` blocks and loops in a migration is treated as if it runs. A loop over a
  known array runs once per entry; nested loops stop being expanded after 1,000 repeats,
  and then run once with their variables unknown. One `up()` is read for at most 20,000
  statements across its loops and helper methods; a migration that runs more is read up to
  that point, with a warning.
- `change()` follows Laravel 11 and newer: the new definition replaces the old one
  completely. Laravel 10 and older kept attributes that were not restated.
- Only `database/migrations/*.php` is read: no subdirectories, no package migrations
  (`loadMigrationsFrom`), no schema dumps (`database/schema/*.sql`).
- Raw SQL is not replayed: `DB::statement()`, `unprepared()`, `affectingStatement()`, PDO's
  `exec()`, and the connection methods that run SQL given as a string, such as
  `DB::update('ALTER TABLE ...')`. A statement that opens with ALTER, CREATE, DROP or RENAME
  TABLE is reported, and the tables it names are marked `unread`; SQL the source does not
  spell out, a migration that does not parse, or a table name Nexus cannot read marks every
  table that exists at that point, and none created later. Statements on rows, indexes or
  views change no column and are left alone. The table of any blueprint statement Nexus
  could not read is marked too, unless the statement is about a foreign key alone, whose
  columns are read all the same. The columns the table has then, and those it dropped, are
  marked with it: a check that would report one of them as nullable or as gone notes it
  instead, since raw SQL or a macro may have changed it or added it back.
- Composite foreign keys (`foreign(['a', 'b'])`) are reported and not recorded.
- A plain `morphs()` gets an integer id, Laravel's default. A project that switches morph
  keys with `Schema::morphUsingUuids()`, `Schema::morphUsingUlids()` or
  `Schema::defaultMorphKeyType()` gets UUID or ULID ids in the database instead; Nexus does
  not read that setting yet, and does not report it. `uuidMorphs()` and `ulidMorphs()` are
  read as written.
- A blueprint passed to code outside the migration class (a static helper, a trait method,
  a closure) is reported, not followed, and so is a method of the migration its class does
  not declare, such as `$this->addTimestamps('posts')` from a parent or a trait, or
  `parent::up()`: every table that exists then is marked `unread`.
- A table created while one of that name exists (on another connection, or behind a guard
  such as `if (! Schema::hasTable('tags'))`, which Nexus takes as holding) is reported and
  marked `unread`: Nexus does not tell which of the two is meant.
- Models that extend a package's model class (for example a permissions package's `Role`)
  are not detected yet, because the package class is outside the project; nothing notes
  them.
- Blueprint macros are unknown to Nexus and are reported, not guessed.
- Route discovery needs a bootable application, and is skipped with `--static`.
- `impact` traces changes in project classes, traits, interfaces, enums, models, migrations,
  route files, config files and views. Changes in tests are listed as not traced, and so are
  route files outside `routes/`, route macros, `singleton()` routes and Livewire routes. A
  view is followed only to the methods of project classes, traits and enums that render it
  and to the views that render it in turn: a view rendered by a route closure,
  `Route::view()`, a page `Route::livewire()` registers, `Mail::send()` given a view name,
  the framework (an error page, a notification's default mail) or a package is not followed,
  nor are the methods a view runs without calling them by name, such as an accessor it reads
  as a property (`{{ $post->excerpt }}`) or a method it calls on a class named by an alias
  (`Str::limit()`), a component class whose parent outside the project is neither Laravel's
  `Component` nor Livewire's, such as a component of a package, a directive the project
  registers (`Blade::directive()`, `Blade::include()`), a view composer, a view path or a
  component namespace other than the default ones, or a Livewire class namespace changed in
  `config/livewire.php`. A method a view calls on an object is matched by its name alone, so
  its change reaches every view that calls a method of the name, on whatever object, unless
  a collection has a method of the name, which is taken for a call on a collection. A config
  value is followed only to the methods of project classes, traits and enums that read it:
  reads in views, route closures and other config files, a value set with `config([...])` or
  `Config::set()` at runtime, and `.env` are not followed, and a key held in a constant or a
  variable reads any value. The router answers a request with the first route that matches
  it, so a new route can take requests a route registered after it answered before; Nexus
  follows a route change to its own action only. The graph is that of the code on disk, so
  code a change deleted is not followed to what used it. A cast reaches a model only through
  the classes it names as strings or `::class`: the class a factory such as
  `AsEnumCollection::of()` is given, and a cast class whose cast interface comes from a
  parent outside the project, are not followed. Of these, only a changed view no method
  renders and a config key built at runtime are noted.
- Test selection is as fresh as the coverage report. A test added since the report is
  selected only when its file changed; a test that covers no line of the source directory
  does not appear in the report at all. A selected test runs with every data set it has. A
  change to a concrete test class that other test classes extend selects its own tests, not
  theirs. Laravel's default `phpunit.xml` covers only `app/`, so changes in routes,
  migrations and config are reached through the graph, or listed as not covered; add those
  directories to `<source>` to have them covered. None of this is noted.
- Doc comments are treated as comments, so a change to an annotation that a package reads
  at runtime is left out, without a note. Whitespace inside strings and heredocs counts,
  because it is part of the value.
- An action's calls to other objects are followed only when the code states the object's
  class, asks the service container for it, or calls a facade. Objects asked for by a name
  built at runtime, untyped properties, and the objects a method returns when it declares no
  return type (a `@return` tag alone included) or comes from outside the project
  (`$post->comments()->first()->delete()`) are not followed yet. Bindings outside the
  classes of the project (`bootstrap/app.php`, packages), contextual bindings
  (`when()->needs()->give()`), `extend()` and the aliases of `config/app.php` are not read.
  A change to what the project registers, in a service provider, the accessor of a facade,
  the `subscribe()` of a subscriber or the attributes of the container, is listed as not
  traced rather than followed to the code that asks for it; one made anywhere else, such as
  a binding in a controller, is not noticed. A job, a mail or a notification is followed
  only from a call that hands it over as Laravel's own helpers and facades do: one built by
  another call (`dispatch($this->job())`) or configured through a variable
  (`$job->onQueue('high')`), a mailer asked for in another way than the `Mail` facade, and a
  queued closure are not followed. A closure listener, an event named by a string
  (`event('user.login')`), the other events Laravel fires itself, such as those of the queue
  (`JobProcessed`) and of authentication (`Login` on `Auth::attempt()`), and the listeners
  of packages are not followed. Of the events of models, a closure held in a variable
  (`static::deleted($forget)`), a closure registered outside a boot method of the model
  (`Post::created(fn () => ...)` in a service provider), a boot method marked with
  `#[Boot]`, the `retrieved` event, the events a model adds through `$observables`, a write
  through a relation Nexus does not read (`morphTo()`), on a query or a relation a variable
  holds (`$comments = $post->comments(); $comments->create()`) or a model gives itself
  (`$this->comments()->create()`), and a model a query finds into a property are not
  followed, and a write inside `withoutEvents()` is followed as if it fired its events.
  Apart from the registrations listed as not traced, none of this is noted: the calls end
  there.
- `check` reads no code outside the project. The traits and parents of Laravel and its own
  packages (`Illuminate\`, `Laravel\`) are trusted to read attributes as Eloquent does;
  those of any other package make a model's would-be findings notices. An interface outside
  the project that extends `Castable` is not seen, so an enum implementing it is taken to
  read `NULL` as `null`. Type aliases declared in a PHPStan configuration file are not read,
  and are taken for classes. Attributes a model sets or removes at runtime, in its
  constructor or in a model event such as `creating`, are not followed. A table that a
  migration drops and creates again starts with no dropped columns.
- A resource created from a relation loaded inside the resource
  (`new UserResource($this->whenLoaded('author'))`), from what another call returns, or in a
  file outside the class paths and `routes/`, is not linked to a model, and the `$collects`
  of a resource collection is not read.
- `check` reads the file of every parent once for each model that extends it, so a chain of
  hundreds of models, each extending the one before, takes tens of seconds.

## Roadmap

The graph is the foundation. Next, in order, toward a first stable release:

1. **Contract integrity:** more checks that the database schema, casts, PHP types and API
   resources agree (nullable columns against accessors and `@property` types, dropped
   columns against `$fillable`, `$attributes` and API resources, renamed columns against
   casts, timestamp and soft delete columns against the table, and the keys of relations
   against the tables they join work today). The JSON of API resources is published as
   OpenAPI and TypeScript contracts, and `contract:changes` fails on a change that breaks
   one, today.
2. **Wider impact:** follow the values calls return (route files, config, views, `app()`,
   facades, jobs, mails, notifications, events, the observers of models and the JSON
   resources code sends are traced, and the jobs, listeners and API resources a change
   reaches are listed).
3. **Backtesting tests:** run the [test backtest](benchmark/README.md#the-test-backtest) on
   the applications of the backtest and publish how often `impact` finds the tests that
   really failed.
4. **Graph queries and AI agents:** done: `graph` finds nodes and shows the edges of one,
   `impact --of` follows a change not made yet, `rules` holds the routes against rules such
   as "a route that writes `users` asks whether the user may", and `mcp` serves all of it,
   the checks and the API contract to coding agents.

## Development

```bash
composer install
composer check        # Pint (lint), PHPStan (level max), Pest; must pass before every commit
composer format       # apply Pint
composer test         # tests only
/opt/homebrew/opt/php@8.5/bin/php vendor/bin/pest    # the suite on another PHP version
composer backtest -- <clones>   # replay the history of Laravel projects (benchmark/README.md)
composer test-backtest -- <clones>   # replay their history against their tests (runs their code)
```

The quality bar:

- PHPStan at level `max` with strict rules, no baseline, checked against PHP 8.4 to 8.6.
- Laravel Pint with the PER Coding Style and strict rules (`pint.json`).
- Pest; every collector has tests against fixture projects, and every command has a
  feature test.
- Architecture tests (`tests/Architecture`) enforce the layers, final classes, strict types
  and named exceptions, so the design cannot drift silently.
- Conformance tests (`tests/Conformance`) run real migrations with `illuminate/database`
  and real API resources with `illuminate/http` (development dependencies only), and
  compare the database and Eloquent with what Nexus replays and reads.
- The [backtest](benchmark/README.md) replays the history of real Laravel applications and
  checks every change `impact` places against an oracle written apart from it.
- Every commit passes the whole bar on its own.
- CI (`.github/workflows/ci.yml`) runs lint and analysis, the test suite on PHP 8.4, 8.5
  and 8.6, and the GitHub Action of this repository on the blog fixture.

The full code style (architecture, SOLID and the other principles, naming, errors,
comments, tests, commit messages) is in [`CONTRIBUTING.md`](CONTRIBUTING.md).

### Layout

Top to bottom, each module uses only the modules below it:

```
bin/nexus                 CLI entry point
action.yml                the GitHub Action that posts the impact on a pull request
check/action.yml          the GitHub Action that checks a project with annotations
benchmark/                the backtests: replay project history against an oracle, and
                          against the project's own tests
  backtest                the entry point of the backtest
  test-backtest           the entry point of the test backtest
  src/                    its code, above every module of src/
src/
  Console/                application, commands and reports; the only layer that prints
  Services.php            composition root: creates every service and connects them
  Impact/                 what a git diff changed, placed in methods, classes and nodes
    Diff/                 unified diff reader
  Rules/                  the rules a project sets for its routes in nexus.json, held against the graph
  Check/                  rules the project must keep, and what breaks them (findings)
    Contract/             models and API resources against the schema
  Api/                    the JSON API resources give, typed from the models and the schema,
                          and how it changed since a base
  Coverage/               which tests ran which code, read from a PHPUnit XML coverage report
  Discovery/
    Migration/            migration finder and parser, schema replay
      Blueprint/          one class per family of Blueprint methods
    Model/                Eloquent models and their tables
    Route/                routes, read through a RouteSource (artisan today)
    Action/               the models each controller action uses
    Job/                  the jobs the queue runs, and the models they use
    Listener/             the listeners of the events, and the models they use
    Resource/             API resources and the models they wrap
    ModelUses.php         the uses edges of actions, jobs and listeners, which those areas
                          share; no area is used at the root of Discovery/
  Analysis/               Analyzer, the Collector contract, results
  Index/                  the Index contract and its SQLite implementation
  Laravel/                Laravel rules mirrored exactly (naming, pluralization, Eloquent,
                          the service container, events, the observers of models, and what
                          Laravel runs for a job, a mail, a notification, a write of a
                          model or a JSON resource it sends)
  Php/                    PHP parsing, class index, call graph, AST helpers, values known
                          from the source
  Project/                the analysed project, its loader, and the runners of its artisan,
                          its git and its tests
  Diagnostics/            what an analysis could not read, with locations
  Graph/                  nodes, edges, ids, kinds, confidence; depends on nothing
  Mcp/                    the Model Context Protocol server and its tool contract; knows nothing of Nexus
tests/
  Fixtures/blog/          a small Laravel project with every case the collectors handle, its
                          tests and their coverage report (write-blog-coverage.php writes it)
  Fixtures/broken/        a project that does not boot and has broken files
  Fixtures/shop/          a project whose migrations all run, for the conformance tests
  Fixtures/suite/         a project whose tests really run, for `nexus coverage` with a
                          real PHPUnit and coverage driver
  Fixtures/library/       a project whose models and API resource break the schema, for
                          `nexus check`
  Datasets/               cases shared by unit and conformance tests
  Architecture/           rules about the code itself
  Conformance/            the replayed schema against a real database; what Nexus reads of
                          accessors, casts, mutators, fillable attributes, defaults,
                          timestamps, soft deletes and API resources, and the JSON they
                          give, against Eloquent and JsonResource; and every check's
                          findings against both
  Unit/, Feature/         Pest tests
```

### Adding a collector

1. Create `src/Discovery/<Area>/<Area>Collector.php` implementing
   `Nexus\Analysis\Collector`.
2. Read the project through `AnalysisContext` (`project`, `classes`, `calls`, the call graph
   every collector shares, `events`, `graph`, `diagnostics`). Add nodes before the edges
   that connect them.
3. Turn a construct you cannot read into a notice with its location. Throw
   `CollectorFailed` only when the whole area is unavailable.
4. Create it in `Nexus\Services` and add it to `analyzer()`. Collectors run in order, so put
   it after the collectors whose nodes it needs. It may use lower layers, never another
   collector area; what two areas share about collecting goes to the root of `Discovery`, as
   `ModelUses` does, and `tests/Architecture` keeps both rules.
5. Add the cases to `tests/Fixtures/blog`, write tests first, run `composer check`, and
   update this README. A new schema construct also goes into a runnable migration of
   `tests/Fixtures/shop`, so the conformance test proves it against a real database.

## License

Nexus for Laravel is open source software under the [MIT license](LICENSE).

Nexus for Laravel is an independent project and is not affiliated with or endorsed by Laravel.
