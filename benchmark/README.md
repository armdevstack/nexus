# Backtest

The backtest replays the git history of real Laravel applications and checks how Nexus
places each commit. It answers two questions with numbers instead of claims: does `impact`
find exactly the code a commit changed, and how far does a typical commit reach? The [test
backtest](#the-test-backtest) answers a third: does the command `impact` prints run the
tests a change really breaks?

Results of the last run are in [RESULTS.md](RESULTS.md).

## What it does

For each project it walks back from a commit, newest first, through up to `--commits`
commits that change a PHP file. Merges are skipped, and so are commits whose parent is not
in the clone. For each commit it:

1. checks the commit out in a temporary worktree of the clone;
2. analyses the project as the commit left it: classes, migrations, models and the models
   each action uses;
3. runs `impact` against the commit's parent, which measures exactly what the commit
   changed;
4. compares the methods and the bodies of classes, traits, interfaces and enums Nexus found
   changed with what the oracle finds.

## The oracle

The oracle reads both versions of each changed PHP file from git and compares their
php-parser syntax trees, without positions or comments, method by method and body by body,
in the classes, traits, interfaces and enums Nexus indexed. A method other than the
constructor counts when it was added or its tree changed and it has a body. A body counts
when the declaration, a property, the order of the properties, an enum case or their order,
a constant, a trait, the constructor or a method without a body changed, when a method was
removed, or when the file's `declare` statements changed.

It is written apart from Nexus on purpose. Nexus rebuilds the earlier version of a file from
the diff and compares printed code; the oracle reads both versions from git and compares
trees. A mistake in either shows up as a disagreement. Both follow one definition of a
change, so agreement shows that Nexus applies the definition correctly, not that the
definition is the right one.

## Reading the results

**Placement** compares Nexus with the oracle:

| Column | Meaning |
|---|---|
| Head | The newest commit read. |
| Commits | Commits replayed. |
| Failed | Commits that could not be measured, for example because Nexus crashed. Each is listed with its error. |
| Methods, Bodies | Changes both found. |
| Precision | The share of what Nexus found that the oracle found too. |
| Recall | The share of what the oracle found that Nexus found too. |

**Impact per commit** describes what `impact` reports:

| Column | Meaning |
|---|---|
| PHP files | PHP files the commits added or changed. |
| Cosmetic | The share of them whose code does the same: comments, layout, unused imports. |
| Not traced | PHP files Nexus cannot place yet, by area: tests, Blade views, translations, routes and config, other code (helper files and other code outside classes, traits, interfaces and enums, and deleted files). |
| Actions hit | Actions affected by one commit: the median and the 90th percentile. |
| Of | The actions in the graph (median over the commits). |
| Time | Analysis and impact together, per commit: the median and the 95th percentile. |
| Memory | The most memory the backtest used while reading the project. Like `bin/nexus`, the backtest raises PHP's memory limit to 1 GiB when it is lower, and restarts PHP with the JIT on when `NEXUS_JIT=1` asks for it. |

The exit code is 0 only when every commit was measured and Nexus agreed with the oracle on
all of them, so the backtest can run in CI.

A shallow clone is reported as such: the commits it holds can differ from those a full clone
replays, because history it lacks can come between them.

## Routes

The backtest never runs the code of the projects it reads, and listing routes needs
`artisan route:list`, which boots the application. So every public method that a concrete
controller declares stands in for a route action. Real applications route fewer of their
controller methods, and some route closures or methods inherited from a parent, so the
action counts differ from what `nexus impact` shows on the same project. A change in a route
file that routes to such a method is placed on its action, a change in a config file on its
values and the actions whose code reads them, and a change in a view on the actions that
render it, so all three count in Actions hit, not in Not traced; the oracle compares methods
and bodies, not route, config or view changes.

## Running it

RESULTS.md was measured on these commits, on an Apple M4 with 16 GB of memory, with
`NEXUS_JIT=1`:

| Project | Repository | Commit |
|---|---|---|
| bookstack | https://github.com/BookStackApp/BookStack | `a2228ecc0f3a643ab6951430e4c54fd50343bc11` |
| firefly-iii | https://github.com/firefly-iii/firefly-iii | `18542db456d7324d2572e9e8d6f5974f463d1960` |
| pixelfed | https://github.com/pixelfed/pixelfed | `665d9f9cc4fc63c842f7c89aa938befe212581ee` |
| snipe-it | https://github.com/grokability/snipe-it | `b9dd911281ebce6d61552dd6491084abb166fe6b` |
| coolify | https://github.com/coollabsio/coolify | `d79e91c97e90f9dbf2de907a9a2708fbdba9544b` |

Clone each project in full, so that the same commits are replayed, and check out its commit:

```
git clone https://github.com/BookStackApp/BookStack.git bookstack
git -C bookstack checkout --detach a2228ecc0f3a643ab6951430e4c54fd50343bc11
```

Then, from the folder that holds the clones:

```
/path/to/nexus/benchmark/backtest --commits=100 bookstack firefly-iii pixelfed snipe-it coolify
NEXUS_JIT=1 /path/to/nexus/benchmark/backtest --commits=100 --format=markdown bookstack firefly-iii pixelfed snipe-it coolify > RESULTS.md
```

`composer backtest -- <clones>` runs the same from the root of Nexus. `--ref` starts from
another commit than `HEAD`, and `--format=json` prints every commit with its numbers and
disagreements. Progress goes to standard error: `.` for a commit where Nexus and the oracle
agree, `D` for a disagreement, `F` for a commit that could not be measured. Ctrl-C stops
after the commit being measured, removes the worktree and reports what was measured so far;
a second Ctrl-C stops at once and still removes the worktree. A run that was killed leaves
its worktree registered in the clone; the next run forgets it. The placement numbers are the
same on any machine; times depend on it. Keep the machine awake for the whole run
(`caffeinate -i` on macOS): a git command that sleep stretches past its time limit fails its
commit.

## Safety

Only git and the static analysis of Nexus run: no code of the projects does, so it is safe
on code you have not reviewed. Commits are checked out in a temporary worktree that is
removed at the end, so the clone's own working tree is never changed. Git runs with hooks
turned off and without the file system monitor, external diff drivers or text conversion.
It still reads the clone's own `.git/config`, so replay only clones you made yourself.

## The test backtest

`benchmark/test-backtest` replays the same commits against the project's own tests, so
unlike the backtest it runs the project's code: read [its
safety](#safety-of-the-test-backtest) first. For each commit that is not a merge, changes a
PHP file outside the tests and has its parent in the clone, newest first, it:

1. checks the commit's parent out in a temporary worktree, installs its dependencies with
   composer and runs every test with coverage, as `nexus coverage` does;
2. checks the commit out with the tests of its parent: the test files the commit changed or
   deleted are put back, and those it added removed, so the old tests meet the new code, as
   they do on a developer's machine before the tests are updated;
3. runs `impact` against the parent with the coverage report of the first run, and takes the
   command it prints to run the tests;
4. runs every test again. A test that passed in the first run and fails now was broken by
   the change of the code. The printed command runs it when `impact` says to run every test,
   or when the test is in one of the files the command names and its `--filter` matches the
   test, as PHPUnit and Pest match it.

### Reading the results of the tests

**Broken tests** compares the tests the changes broke with the commands `impact` printed:

| Column | Meaning |
|---|---|
| Head | The newest commit read. |
| Commits | Commits replayed. |
| Failed | Commits that could not be measured, for example because composer could not install the dependencies, the tests stopped before they wrote their JUnit log, or Nexus crashed. Each is listed with its error. |
| Breaking | Commits whose change of the code broke a test. |
| Broken | Tests the changes broke, each data set apart. |
| Run | Of them, the tests the command `impact` printed for their commit runs. |
| Recall | Run over Broken: the share of the broken tests the commands run. |

**Tests per commit** describes the commands:

| Column | Meaning |
|---|---|
| Passed before | The tests that passed before the change, the median over the commits. Tests that failed or were skipped before it, for example because a database they need is missing, are left out of every number. |
| Run | The share of the tests that passed before the change that the printed command runs: the median and the 90th percentile. |
| Every test | Commits for which `impact` said to run every test, because a file every test can depend on changed, such as `composer.lock` or `phpunit.xml`. |

Each broken test the printed command does not run is listed under Missed. The exit code is 0
only when every commit was measured and the commands ran every broken test. A test that
fails now and then counts as broken when it happens to fail in the second run, so read the
missed tests before drawing a conclusion from one.

### Running the test backtest

It needs a PHP with PCOV or Xdebug (`pecl install pcov`), composer, and a clone set up so
that its tests pass: the `.env` files and the databases they name. The tests run in the
worktree as they would in the clone: the files of the clone that git ignores and whose paths
start with `.env`, such as `.env.testing` or `.envs/ci`, are copied into the worktree, and
those git tracks come with each commit. From the folder that holds the clones:

```
/path/to/nexus/benchmark/test-backtest --commits=20 --php=/path/to/php bookstack
/path/to/nexus/benchmark/test-backtest --commits=20 --format=markdown bookstack > TESTS.md
```

`composer test-backtest -- <clones>` runs the same from the root of Nexus. `--php` names the
PHP that runs composer and the tests (the PHP running Nexus when it is left out),
`--composer` the composer script it runs (`composer` on the `PATH`), and `--ref` and
`--format` work as for the backtest. Progress goes to standard error: `.` for a commit whose
broken tests the command runs, `M` for one with a broken test it misses, `F` for a commit
that could not be measured. Ctrl-C works as for the backtest, but it stops the tests being
run as well, so a commit that fails as the replay stops is left out of the report. Each
commit runs the whole suite twice, once with coverage, so `--commits` is 20 unless given; a
run of the tests is stopped after two hours, and composer after 30 minutes.

### Safety of the test backtest

The test backtest runs the code of the projects: their tests, and the composer plugins their
dependencies bring (composer runs without the scripts of `composer.json`). Run it only on
code you trust, on a machine and with databases its tests may change: the tests use the
`.env` files of the clone, so a test that refreshes the database refreshes the one they
name. Git runs as it does for the backtest, and the clone's own working tree never changes.
