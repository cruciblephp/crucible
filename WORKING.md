# Crucible v2 — working notes

**Status:** working notes, not a proposal and not a handoff. This file records direction,
measurements and open questions; it is not a contract and nothing in it is a requirement.
The binding contract is a `D-xxx` entry in `DESIGN.md`, and what shipped is `RELEASE.md`.
Where this file and a decision differ, the decision wins. Renamed from `proposal-v2.md` on
2026-12-06; below, "the proposal" means these notes.

2.0 is still the break behind "Foreign names only when declared" and the core's interfaces.
D-200 to D-212 record what is built. `main` is the v2 line and ships as pre-releases until
2.0 is stable; `v1`, also published as `1.x`, keeps the 1.x line in maintenance (1.5.1,
2026-11-30). "Open decisions" lists what waits on the owner.

## What changed from the proposal, and why

The name changed because the old one invited the wrong reading. A proposal sounds like a
handoff to implement literally; these are working notes, and the decisions are the contract.

- **Markdown tests became a file dialect, not a sample runner.** The first draft made a
  fenced block a script and the `text` block under it the assertion. That model needs
  output normalization, `not run` comments and stamps to stay honest, and it cannot use
  datasets, `uses()`, hooks, coverage or snapshots. D-208 makes a `.crucible.md` the
  crucible dialect written in Markdown: its `php` blocks are the file, and assertions are
  calls. D-210 makes the scope Markdown too; D-211 lets one document hold several test
  files, sharing definitions but not mutable state. Assertions are a stronger contract
  than transcripts, and Markdown then gets the engine's whole feature set. The doc-sample
  runner is a different product and a later decision; it is not a prerequisite here.
- **The JavaScript tier stopped naming Vitest.** D-212 registers a JavaScript suite and
  runs any binary that speaks Vitest's command line and JSON report; `->vitest()` remains
  the historical alias. Crucible orchestrates a runner; it should not take the runner's
  name.
- **A canary runs before the self-hosted suite.** D-209 runs four tests with known
  outcomes in plain PHP and checks the event stream and exit code. A suite that runs on
  itself can go green with itself; the canary is the check that does not need an oracle.
- **The 2.0 bar did not move.** The Markdown work is a 2.x decision, not part of 2.0's
  break and core interfaces. "Built" is used only where a `D-xxx` and its measurement
  exist.

## Status

**Built and measured on this working copy, 2026-12-06.**

- D-208: a `.crucible.md` is the crucible dialect written in Markdown; D-210: `crucible.md`
  is its scope; D-211: one document holds several test files, sharing definitions but not
  state; D-212: the JavaScript suite is runner-agnostic.
- D-213: the document's identity reaches the runner. Isolation groups by `(anchor, name)`;
  the dependency repair pass blocks by the same key, so a later test file's `depends()` waits
  for its own prerequisite; `depends()` is refused across a duplicated name or another test
  file; a compiled Markdown symbol forces full discovery; a bare worker-manifest name matches
  only a unique name; a JavaScript fence needs a covering suite; a cell that cannot compile is
  one errored test; an anchor is `[a-z0-9-]+`.
- D-209: the canary is built here and green, with a two-file fixture (`conformance/canary.php`).
- D-214: the duplication check inherits phpcpd's own thresholds (`null`); the panel's 70 is an
  explicit choice, not the adapter's default.

**Evidence.** `composer check` on `main` reports 2136 tests, 2081 passed, 0 failed, 54
skipped, 1 untested — the untested is the pcov driver, which its own PHP 8.3 CI job runs; the
skips are the absent oracles, named. With `phpcpd-main/` installed, `DuplicationCheckTest` runs
against the real detector (7 passed) and names the `.crucible.md` clone by its Markdown line;
without it, those tests skip. `MarkdownWorkbookTest` pins shared definitions, hook order, a
filtered run that still builds the earlier files, and one worker under `--parallel`;
`MarkdownScope.crucible.md` pins the `crucible.md` scope; `MarkdownCacheTest` pins the prune;
`SnapshotAnchorTest` runs with the independent spatie/PHPUnit oracle or skips by name. The
Markdown CLI tests share one `MarkdownProject` utility, and the detector reports no clone in
`tests` when the oracle is installed. Each identity fix was armed: reverting the isolation key,
the dependency check, or the compiled-symbol check makes its test fail.

**Open.**

- The pcov driver is untested on the xdebug matrix by driver separation; the dedicated PHP 8.3
  job runs it. The snapshot oracle is installed in CI; without it, the test skips by name.
- The documentation-sample runner from the earlier draft is a separate product, not a
  prerequisite here.

**What "built" means here.** A decision and a measurement, not a proposal line that has been
implemented.

## The idea

Crucible is one engine with several dialects (D-008). PHPUnit, Pest, the crucible
dialect and the inline dialect are not compatibility layers. They are different ways to
write the same test: each compiles to the same `TestDefinition`, and they mix in one
run, with one report, one cache and one schedule.

v2 adds what was not there when that design was written:

- **Tests in Markdown.** A code sample in a doc page is a test, in PHP, JavaScript,
  TypeScript or Vue, and the output block under it is its assertion. The docs cannot drift from the code.
- **Markers.** A comment that names a test, in a page or in PHP code. A marker proves
  the test exists and lets it be run; in a page it also shows the result. It is a
  comment, so it costs nothing in production.
- **Binding in `crucible.php`.** Which pages and which code belong together is declared
  in the configuration, never inferred.
- **The stamped page.** A page is its own report: the samples, their results, a
  changelog and the stamp of the last run, in one self-contained file.

- **Orchestrated suites.** A suite that needs real PHPUnit or Pest runs on the real
  binary, and its results join the same run, as Vitest's already do.
- **Run only when conditions change.** A test whose world has not changed since it last
  passed is not run again; its result is reused, and said to be reused.
- **Redundant tests found.** Suites that agents grow by thousands get a report of the
  tests that add nothing, for a person to collapse or remove.
- **Editors.** A VS Code extension and Vim/Neovim integration, both reading the one event
  stream.

v1 is in maintenance and takes fixes only (README). v2 is the next package line, and it
is a major because of one deliberate break, below.

**2.0 is the break and what the core exposes, nothing else.** It ships "Foreign names only
when declared" and the three core interfaces under "Editors" (a location on every test, a
JSON listing, running a test by location). Each other piece is its own `D-xxx`, with its
own gate, landing on 2.x as an addition: Markdown tests, markers and stamps first, then
orchestration, then the result cache, then redundant tests. The editor clients are separate
packages with their own versions, clients of the event stream, not of the engine. One gate
of ten checks for eight features would hold the break behind the slowest of them.

## Foreign names only when declared

v1's drop-in mode stands in for PHPUnit and Mockery: it aliases their class names
(`src/Compat/PhpUnitCompatibility.php`, `MockeryCompatibility.php`) whenever the real
package is absent (D-019, D-060), and declares the pest dialect's functions (`test()`,
`it()`, `expect()`, `uses()`, `pest()` …) in the global namespace
(`src/Dialect/Pest/functions.php`). The Pest plugin proxies claim `Pest\Laravel\`,
`Pest\Livewire\` and `Spatie\Snapshots\` (`src/Bridge/Pest*/functions.php`, D-093, D-094).
That was the proof that one engine runs real suites unchanged: Monolog, phpcpd, a Laravel
app. What is wrong with it is not where the swap happens: the aliases are `class_alias()`
calls made in the test process before the bootstrap (`ProcessSetup::compatibility()`),
and nothing is written to `vendor/`. What is wrong is that the claim is **inferred** (from
which packages are installed) and **unbounded** (a project's own tests may keep naming
`PHPUnit\` and never learn they run on Crucible).

Removing the aliases outright leaves no engine path for a framework whose own base classes
name PHPUnit. Laravel's testing code, measured on `laravel/framework` 13.44.1 by every
`PHPUnit\` name under `Illuminate/Testing` and `Illuminate/Foundation/Testing`, reaches:

| Names | When |
|---|---|
| `Framework\TestCase`, `Framework\Assert`, `Framework\ExpectationFailedException`, `Framework\Exception`, `Framework\Constraint\Constraint`, `Framework\Constraint\LogicalNot` | always: `Foundation\Testing\TestCase` extends `TestCase`, `Testing\Assert` extends `Assert`, `TestResponseAssert` catches `ExpectationFailedException` |
| `Metadata\Annotation\Parser\Registry` | behind `class_exists()` |
| `RunnerInterface`, `Options`, `WrapperRunner`, `Event\Facade`, `TextUI\Configuration\PhpHandler` | only for `artisan test --parallel` on the real runner |

The project cannot edit those files, and the import rewrite below cannot reach them. An
import rewrite fixes the project's own code; vendor code needs the names to exist.

**v2 rule: Crucible claims a foreign name only when the configuration declares it, and
only for code the project cannot edit.**

- **Declared, never inferred** (D-199's rule). The aliases load only under
  `->phpunitCompatibility()`; the Mockery names only under a new `->mockeryCompatibility()`
  of the same shape. The automatic default (`null`: on when the package is absent) is
  removed. `crucible migrate-config` writes the line, as it does today for D-196.
- **Set up in the process, never in vendor.** Unchanged from v1: `class_alias()` in
  `ProcessSetup` before the bootstrap. Nothing written to, or claimed at, a vendor path; no
  Composer `replace` or `provide`. D-019's refusal stays: with the real package's classes
  already loaded, enabling fails before aliasing anything.
- **Eager, not lazy.** All of the declared map loads at once. An alias installed on demand
  by an autoloader would miss `catch (ExpectationFailedException $e)` and `instanceof`,
  which never autoload, and `TestResponseAssert` relies on the catch.
- **Undeclared, a miss is named.** Without the declaration, a load error that names a
  mapped class (`Class "PHPUnit\Framework\TestCase" not found`, thrown as an `Error` when a
  file extends it) is reported with the line to add, `->phpunitCompatibility()`. The hint
  rides on the error; nothing throws from an autoloader, because vendor code probes with
  `class_exists()`, which runs the autoloaders and must keep answering false.
- **Said.** The run names the declaration (`Aliased: PHPUnit names, answered by
  Crucible (->phpunitCompatibility())`), so a reader of the output knows the names are
  Crucible's: in the header of the console views, at the top of the map's report.
- **Not for the project's own code.** A project file that names a declared foreign name
  (`use PHPUnit\Framework\TestCase;`, `Mockery::mock()`) is a `crucible doctor` problem
  (exit 1, D-186), with the file and line. There is no per-run count: it would scan every
  own file on every run, and the doctor is where a migration is checked (D-200).
- **One map.** `PhpUnitCompatibility::aliases()` stays the one home of the names: the
  run-time aliases, `stubs/phpunit.php` (D-177) and the rewrite all read it.

The project's own code uses Crucible's names:

- **PHPUnit dialect:** each `PHPUnit\…` import becomes the class the alias map answers,
  `use LucianoPereira\Crucible\Framework\TestCase;` for `PHPUnit\Framework\TestCase`.
  There is no second table.
- **Pest dialect:** its functions (`it()`, `expect()`, `uses()` …) stay global, and a
  `.pest.php` file declares them itself (D-207), so its files need no rewrite.
- **The rewrite is a command,** `crucible migrate-names` (D-200): it lists what the doctor
  reports as rewrites and writes nothing; `--auto-fix` writes them after a full-file
  `FixManifest` backup; `--revert` restores them. It rewrites class names.

A suite then has three honest paths:

- **The engine, own names only.** A plain project: no declaration.
- **The engine, with declared names.** A framework whose vendor code names PHPUnit, such
  as Laravel: `->phpunitCompatibility()`, the project's own files rewritten. With real
  PHPUnit installed this is D-196's migration mode, unchanged; without it, the aliases
  answer every name.
- **The real runner.** The suite is orchestrated (below, a 2.x decision). Its tests do not
  change.

Mockery is a library, not a runner. Installed, it works unchanged on the engine and in an
orchestrated suite. Absent and undeclared, `class_exists('Mockery')` is false and
Laravel's teardown skips it (`InteractsWithTestCaseLifecycle`); declared,
`->mockeryCompatibility()` serves its names to vendor code that needs them. The project's
own doubles use Crucible's names.

1.x keeps drop-in mode, with fixes only.

## Prior art: Hallmark

When Crucible's dialect model was designed, [Hallmark](https://github.com/cruciblephp/hallmark)
did not exist. It now does this by hand, in one PHPUnit test
(`tests/Docs/DocsSamplesTest.php`):

- 55 `php` blocks in the README and `docs/*.md`. Each runs as a plain script in its own
  process.
- 40 `text` blocks. The one under a sample is the expected output; dates are normalized,
  nothing else may move.
- 17 `<!-- not run: ... -->` comments, some naming the test that holds the sample
  instead. That is already a marker, but free text that nothing checks.

v2 makes that pattern a dialect: the same rules, discovered by Crucible, with stable
ids, checked markers and a stamped report.

## Prior art: terse's recorded cases

`terse` tests a macro's report without running the macro: a case is a `json` fence of the
run's results and a `text` fence of the report, and `terse macro --test` re-renders the
report from the recording, runs no step, refuses a recording whose shape no longer matches,
and names the first differing line. It says plainly that this proves the body, not that a
file or a server is as recorded: the live run is the check.

v2 keeps the shape and drops the recording. The tool-written half of a page — markers,
changelog, stamp — is a rendered report, and a changed sample or output is a person's
decision, never a refresh; but there is no `run: data` marker to render from and no offline
render check. The live run is the proof, so a page cannot be green from a recording. What
survives is terse's rule that a stale shape is named by its first differing line and the
next command, not summarized.

## What v1 already has

In-file tests already ship as the inline dialect (`MANUAL.md` §3, D-014/D-035):

- `#[Check(args, returns:, throws:)]` — constant input/output rows on a function or
  method, private methods included.
- `@crucible expect(...)` — one-expression doctests in a docblock. They execute.
- `crucible lint-inline` — PHPStan over the doctests through shadow files.

D-014 declined test methods inside production classes, because PHP has no dead-code
elimination. v2 keeps that decision: markers give code a link to its tests without
shipping test code.

v1's automatic drop-in mode does not carry over: see "Foreign names only when declared".

## The pieces

| Piece | Where | What it is | Written by |
|---|---|---|---|
| Inline test | docblock / attribute | `#[Check]` row or `@crucible` doctest (v1) | a person |
| Markdown test | `README.md`, `docs/*.md` | a code block and the `text` block under it | a person |
| Test file | `tests/` | any dialect | a person |
| Orchestrated suite | `tests/` | a suite run by the real PHPUnit, Pest or Vitest binary | a person |
| Marker | a page or a PHP comment | a reference to a test by id | a person; Crucible fills it in a page |
| Binding | `crucible.php` | which pages and code belong together | a person |
| Stamp and changelog | the page | the last run and the history of its outcomes | Crucible |

Crucible writes in exactly one place: marker bodies in a page (and a marker's missing
closing `<!--/-->`, as sigilmd does). It never writes a sample, an expected output, a
PHP file or the configuration.

## Markdown tests

What a person writes, in `docs/handlers.md`:

````md
`FingersCrossedHandler` holds a request's records and writes them only if one reaches
its activation level:

```php test=fingers-crossed
use Hallmark\Formatter\LineFormatter;
use Hallmark\Handler\FingersCrossedHandler;
use Hallmark\Handler\StreamHandler;
use Hallmark\Level;
use Hallmark\Logger;

$stream = new StreamHandler('php://stdout');
$stream->setFormatter(new LineFormatter("%level_name%: %message%\n"));
$log = new Logger('app', [new FingersCrossedHandler($stream, activationLevel: Level::Error)]);

$log->debug('cart loaded');
$log->error('card declined');
```

```text
DEBUG: cart loaded
ERROR: card declined
```
````

The rules, taken from what Hallmark already proves:

- **A fenced code block is a test.** It runs through the runner for its language (below).
  No test vocabulary appears in the docs: a reader can copy the sample as it is.
- **Each sample stands alone.** There is no shared setup between samples, as in
  Hallmark: a sample a reader copies must work on its own. It carries its own `use`
  lines, as Hallmark's README samples do; the runner injects no imports.
- **The `text` block under it is the assertion.** The sample's output must match it.
  It is written by a person and never generated, so it is a real claim, not a snapshot.
- **Without a `text` block, the claim is that it runs.** No error and nothing on stderr,
  the same smoke claim a bare `#[Check]` makes.
- **Volatile values are normalized.** Dates and times by default. A project declares
  more in `crucible.php` with `->normalize(pattern, placeholder)`. Nothing else may move
  between runs.
- **`<!-- not run: reason -->` skips a block** that is not a program (a signature, a
  config excerpt). The reason is required.
- **Ids.** A block is `docs/handlers.md::L12` by its line, in the same
  `path::name` shape as every other test id (D-010). A named block,
  ` ```php test=fingers-crossed `, is `docs/handlers.md::fingers-crossed` and keeps its
  id when lines move. Only a named block can be the target of a marker or have its own
  changelog line.
- **PHP samples are type-checked.** `crucible lint-inline` analyses `php` blocks through
  the same shadow files it already uses for doctests.

### Runners by language

The shape is the same in every language: the block, the output block under it, ids,
markers and the stamp. Only what runs the block depends on its fence, the D-008 model of
one engine with many frontends:

| Fence | Runs through |
|---|---|
| `php` | a plain PHP script in its own process, with the project's bootstrap |
| `js`, `ts`, `vue` | the project's Vitest suite, `->vitest(...)` (D-079) |
| any other language | a runner a plugin registers for that language (D-098) |

- **JavaScript is orchestrated, not reimplemented** (D-079). The sample runs inside the
  project's own Vitest setup, so its imports, aliases, `.vue` transforms and Vite config
  work as they do in the app. Its result lands on the same event stream, tally and stamp
  as the PHP samples.
- **A JavaScript sample's output is defined before it is matched.** Vitest's JSON report
  carries outcomes, not what a test printed, so matching a `text` block needs the sample's
  `console` output collected; the decision names how. A `vue` block has no output until
  the decision says what it is (the rendered HTML, say); until then `vue` is not a
  runnable fence, and gate 5 waits for it.
- **Markers cross languages.** A docblock in a `.ts` file can name a PHP sample, and a PHP
  docblock can name a Vue one. Source discovery reads only `->source()` PHP files today,
  so the decision names the JavaScript files scanned for markers.
- **Never a silent pass.** A block whose runner is configured but cannot start (Vitest not
  installed, say) is an errored test, never a skip (D-079, D-183). A block in a language
  with no runner is prose, and the stamp counts it on its own (`3 not runnable`), so it
  is visible rather than dropped.

## Orchestrated suites

A suite can run on the engine, in any dialect, or on the real binary that owns it:

```php
->testSuite('unit', 'tests/Unit')                                // the engine, any dialect
->testSuite('feature', 'tests/Feature', runner: Runner::PhpUnit) // the real vendor/bin/phpunit
->testSuite('legacy', 'tests/Legacy', runner: Runner::Pest)      // the real vendor/bin/pest
->vitest('resources/js')                                         // already orchestrated (D-079)
```

This is D-079's rule applied to PHP: **orchestrate, not reimplement**. Crucible spawns the
real binary, reads its TeamCity output, and translates each test onto the one event
stream: the same tally, report, exit code, markers and stamps. TeamCity output is
line-based, streamable and already what IDEs consume, so it is the stable contract, as
Vitest's JSON is; reading it keeps "No XML". Its location hints carry the test's file, so
an orchestrated test gets a normal `path::name` id and a marker can name it.

- **Laravel chooses.** The framework's `TestCase` names PHPUnit's. On the engine it runs
  through declared names ("Foreign names only when declared"); orchestrated, it runs on
  the real binary. Either way Crucible integrates through what it owns, its bootstrap,
  its configuration and `php artisan test` (D-029), never by changing vendor code.
- **Selected files reach the binary as arguments.** How many paths the real CLI accepts,
  and what it does past that, is measured before the decision, and gate 6 runs a selection
  through it.
- **What an orchestrated suite gets:** results, the tally, file-level impact selection
  (Crucible passes the selected files), markers and stamps.
- **What it does not get:** the engine's own features, such as global-state isolation,
  flaky classification, per-test coverage edges and Crucible's scheduling. The choice is
  made per suite in the configuration, so nothing degrades silently.
- **Never a silent pass** (D-079, D-183). A configured binary that is missing, or that
  reports no tests, is an errored test, not a green run.

The engine stays the product. D-008 contrasts Crucible with wrapping PHPUnit, and that
still holds: orchestration is how Crucible works with a real runner a suite depends on,
not a replacement for the engine.

## Markers

A marker names a test by its id. The syntax is sigilmd's own `name: key=value` form
(`<!--[[ badge: id=... ]]-->`), not a new one:

```md
<!--[[ test: id=tests/PHPUnit/AssertLogTest.php::testItWarnsOnRetry ]]-->
```

```php
/**
 * Writes the held records once one reaches the activation level.
 *
 * [[ test: id=docs/handlers.md::fingers-crossed ]]
 */
final class FingersCrossedHandler
```

- **It proves the test exists.** A marker naming an id that does not exist is a hard
  error, so a renamed or deleted test cannot leave a dangling claim. Hallmark's
  "`tests/PHPUnit/AssertLogTest.php` holds it" becomes a checked reference.
- **It is checked on every run.** Source discovery already pre-filters `->source()`
  files for `#[Check]` and `@crucible`; it also looks for `[[ test:`, so a PHP marker is
  validated without a separate step.
- **It runs the test.** `crucible --marker src/Handler/FingersCrossedHandler.php` runs
  every test marked in that file, through the normal runner.
- **In a page, it shows the result.** Crucible fills a page marker with the test's
  outcome. A marker in PHP is a reference only and is never written: Crucible does not
  write into source files.

## Binding in `crucible.php`

Neither the page nor the marker names the source it belongs to. The binding is declared
in the configuration, the same "declared, not inferred" rule as `->environmentFile()`
(D-199):

```php
return Crucible::configure()
    ->bootstrap('vendor/autoload.php')
    ->source(include: ['src'])
    ->docs('README.md', 'docs/')
    ->bind('docs/handlers.md', 'src/Handler/')
    ->bind('docs/formatters.md', 'src/Formatter/')
    ->changelogKeeps(Keep::sinceRelease()->atLeast(5));
```

- `->docs()` names the pages that are discovered as Markdown tests and stamped.
- `->bind(page, source)` declares the code a page documents. Both sides must exist.
- **Every page has a binding.** A page under `->docs()` with none is a hard error, as a
  page without a stamp is. Binding an unbound page to all of `->source()` would infer what
  D-199 says is declared, and every commit that touches the source would change every
  such page's fingerprint, so `--docs --check` would fail until someone restamped.
- **A binding is per file.** A directory is allowed because it is a set of files; a
  class or a method is not. File level is the granularity D-036/D-041 chose, and the
  fingerprint is defined over file contents, so a method binding would need hashing
  below the file and could no longer be recomputed from files alone. A page about one
  class binds to that class's file.

### Impact selection

Markdown pages are a new dialect, so their selection is new; no existing selection
changes.

- **A sample is scanned like any test file.** It runs as a script, so the reference
  scanner reads it the same way and finds the classes it uses (the static half of
  D-036).
- **A binding adds edges, never removes them.** Selection is the union of the scanned
  edges and the bindings, so a change in `src/Handler/` selects `docs/handlers.md`
  even when no sample names the changed class. When uncertain, run more, never select
  less.
- **JavaScript samples narrow the Vitest way.** A changed `.vue` file selects through
  `vitest related` (D-080), and the page's binding adds its edge as for PHP.
- **`--docs --check` checks every page's fingerprint** whatever `--changed` selected,
  so a page selection skipped still cannot go stale on `main`.

The configuration is read when a page is written. Everything a reader needs is then in
the page itself, including its binding.

## The stamped page

A page is self-contained: it carries its samples, their results, its history and the
stamp of the last run. It can be read and trusted without the configuration, a log or
CI.

The same page after `crucible --docs`:

````md
<!--[[ run: changelog ]]-->
- 2026-11-27 · 3f9a1c2b7d40 · fingers-crossed: failed → passed
- 2026-11-20 · 8e21f0a9c3b5 · release 2.0.0
- 2026-11-20 · 8e21f0a9c3b5 · fingers-crossed: added, passed
<!--/-->

...the samples and their output blocks, unchanged...

Holds the test: <!--[[ test: id=tests/PHPUnit/AssertLogTest.php::testItWarnsOnRetry ]]-->passed<!--/-->

<!--[[ run: stamp ]]-->Crucible 2.0.0 · PHP 8.4 · sources 3f9a1c2b7d40 · binds src/Handler/ · 12 passed, 1 not run<!--/-->
````

### The stamp

Every page under `->docs()` must contain a `run: stamp` marker; a page without one is a
hard error, because without it the page cannot carry its own proof. The `run: changelog`
marker is optional.

The stamp states the last run of the page: Crucible and PHP versions, the **source
fingerprint**, the binding and the totals.

The fingerprint is a SHA-256 over the sorted paths and contents of everything the
page's results depend on, shown as 12 hex characters:

- the page's samples and expected outputs;
- the bound source files;
- every test file a marker in the page names;
- the environment, as the existing rules define it: `crucible.php`, the bootstrap,
  `composer.lock` and every `->environmentFile()` (D-036), and for JavaScript samples the
  lockfile and the Vite and Vitest workspace files (D-192).

It is computed from files, not from git, so anyone can recompute it from a checkout.
`composer.lock` is in it, so a dependency update restamps every page in the same commit:
a new dependency version can change what a sample prints, and the stamp says it was
checked.

The Crucible and PHP versions in the stamp are those of the run that last **changed** the
page. They are not in the fingerprint, and a run on another version that sees the same
outcomes and fingerprint writes nothing, so two developers on 8.3 and 8.4 do not rewrite
each other's stamps.

### The changelog

The changelog records outcomes, not runs. A line is added only when something changes:
a named test's outcome, a test added or removed, or the totals of unnamed samples. Each
line carries the date and the fingerprint of the run that saw the change.

`crucible --docs --release 2.0.0` writes a release line. Releases are defined by the
project, in the page, so retention needs neither git nor the network.

Retention is set once, in `crucible.php`:

| Rule | Keeps |
|---|---|
| `Keep::runs(n)` | the newest `n` change lines |
| `Keep::sinceRelease()` | lines since the newest release line, and that line |
| `->atLeast(n)` / `->atMost(n)` | a floor or a ceiling on any rule |

Pruning only removes lines, and only when the page is written. No rule reads the clock:
an age rule (`90 days`) would prune on a rerun months later with nothing changed, and a
rerun must be a no-op.

### Writing and verifying

- **`crucible --docs`** runs every page and every test its markers name, then writes the
  marker bodies. It is run locally, and the page goes into the same commit as the code.
- **A plain `crucible` run** executes the Markdown tests like any other test and never
  writes a page.
- **`crucible --docs --check`** is the CI command and never writes. It fails when:
  - any outcome differs from what the page states, or
  - the fingerprint differs from the current sources.

  It compares outcomes and the fingerprint, never the runtime, so a PHP matrix verifies
  one page. A sample whose output differs on one PHP version fails on that version:
  the page is wrong there.
- **A failing test is written too.** Its marker shows the failure, the changelog records
  `passed → failed`, and the run exits non-zero. A page never hides a red result.
- **A rerun is a no-op.** The same sources and outcomes write a byte-identical page, on
  any runtime, as sigilmd does.
- **A stale shape is named, not summarized.** A sample added, removed or renamed, a marker
  whose id is gone, a binding that no longer exists, a fingerprint component missing from
  the page: each is a hard error naming the thing and the next command. "The page is stale"
  is not an error message.
- **No findings is a failure.** A page under `--docs` with no samples, a marker with no
  target, an orchestrated runner that reports nothing: an error, never a green.
- **A merge conflict is resolved by the rerun.** Two branches that both change a page's
  sources both restamp it, and their marker bodies conflict. The marker bodies are
  Crucible's, so no hand merge is right: take either side and run `crucible --docs` on the
  merge. The changelog keeps the side taken; full history belongs to git ("Not a history
  store"). With several agents or windows on one repository this happens daily, so the
  manual says it where it explains `--docs`.

### The promise

> Every page on `main`, and at every tag, carries the stamp of a run on exactly the
> sources it ships with, and CI proved its outcomes on that commit.

This holds with the `AGENTS.md` release checklist unchanged: the page is committed with
the code, CI runs on that exact commit, and only then is it tagged. CI never commits.

### The run log

The page is the record that persists. A project that also wants every run elsewhere
turns on one more reporter, a view of the event stream like the others (D-025):

```php
->runLog('build/runs.jsonl')
```

It writes one JSON line per run in Hallmark's record shape, so any tool that reads
Monolog's JSON reads it: `INFO` for a green run, `ERROR` for a red one, the totals and
changes in `context`. Crucible writes the shape and does not depend on Hallmark. The
page never reads the log.

## Run only when conditions change: the result cache

The real cost of a test suite is running tests that will pass again: every run re-proves
passes that nothing could have changed, and agents add tests by the thousand. Selection
(`--changed`, `--related`) narrows a run against a git ref; it answers "what did this diff
touch", not "has this test's world changed since it last passed". RESEARCH.md §3 already
names the missing half from Pest 5's TIA: reuse stored results for tests a change does
not reach.

**Every test carries a fingerprint of its world:**

- its own file;
- the transitive closure of what it depends on, the static edges (D-036) and the
  observed coverage edges (D-041);
- the environment, the same set the pages use (`crucible.php`, the bootstrap,
  `composer.lock`, `->environmentFile()`, and the JavaScript lockfile and workspace files
  for Vitest);
- every file an `->impactRule()` routes to one of the test's groups (MANUAL §8). A rule
  exists because the dependency graph cannot see those files: a browser test reads
  `resources/` through the build, so an edited stylesheet must change its fingerprint, or
  its last pass is reused over a broken screen.

**What the fingerprint cannot see is named before the cache ships.** Static and coverage
edges see PHP files a test loads or executes. A test also reads what they miss: a fixture
or JSON file opened by path, a Blade source (coverage sees the compiled view), a
translation file, the clock, a database server, a process it starts. The decision lists
each kind and says how it is seen, or which tests it makes uncacheable; gate 7 proves the
list on a false green.

When the fingerprint matches the test's last **pass**, the test is not run and the pass is
reused. No git ref is needed: it works on any run, the way build systems cache test
results.

The rules, because a false green is the worst outcome:

- **Only a pass is reused.** A failure, an error or a skip always runs again.
- **A reused result is never shown as a fresh one.** The report, the tally and the stamp
  count them apart: `1,200 passed (1,140 reused, 60 ran)`.
- **Never cached:** a test classified as flaky; a test with no observed edges yet; a test
  in an orchestrated suite, whose dependency closure Crucible cannot see; a test that opts
  out.
- **A release run is fresh.** `--fresh` ignores the cache, and the CI run on the exact
  commit that gets tagged uses it. Reuse is for the local loop, agents and pull requests,
  not for the proof behind a tag.

This decision also closes issue #31's #2, fingerprinting the observed map: that
fingerprint is the core of the cache.

## Redundant tests

A suite that grows by thousands of generated tests needs a way to find the tests that add
nothing. This is research before code: the area is well studied, and it has a known trap.
(Citations to be checked against publisher pages before they enter RESEARCH.md.)

- **Test-suite reduction** keeps a minimal subset that covers the same requirements
  (Harrold, Gupta and Soffa, ACM TOSEM, 1993).
- **The trap:** reducing by coverage alone can lose fault detection (Rothermel et al.,
  STVR, 2002). Two tests that cover the same lines are not the same test.
- **The stronger signal is mutation subsumption** (Kurtz, Ammann et al., 2014): if test A
  kills every mutant that test B kills, B is a candidate. Crucible already has the data,
  through `crucible mutate` and `crucible mutation-index`.

**`crucible redundant` reports; it never deletes.**

| Finding | Signal | Suggested action |
|---|---|---|
| Subsumed test | its covered lines **and** its killed mutants are a subset of another test's | review, likely remove |
| Structural duplicate | the same body apart from literals | collapse into one `table()` or dataset |
| Test with no claim | no assertion, or only ones that are always true | remove, or give it a claim |
| Duplicate description | the same name twice in one file | rename |

The last two are the lint rules RESEARCH.md §3 notes in Pest's PHPStan plugin, built
once for every dialect. The report is text and JSON, so an agent can act on it; a person
approves every removal. Fewer, denser tests also make the cache sharper.

## Editors

A **VS Code extension** and **Vim/Neovim integration** follow 2.0 as separate packages with
their own versions. Both read the event stream (D-009, `--log-events-json`), the versioned
contract that already exists, so each is a thin client with no test logic of its own, and
neither holds the engine's release.

- **VS Code:** an extension on the Testing API: the test explorer, run and debug from the
  gutter, reused results shown apart from fresh ones, a marker in a docblock shown as a
  CodeLens with its test's result, and a Markdown page's stamp.
- **Vim:** a `vim-test` strategy for the plain command, and a reporter in quickfix form
  (`file:line: message`).
- **Neovim:** a `neotest` adapter that reads the same stream.

What the core adds so that both work, in 2.0:

- `--list-tests-json`, beside `--list-tests-xml`. `--list-tests` keeps printing one test
  per line: its output is read by people and scripts, and D-135's snapshots hold it.
- a `file:line` location on every test in every PHP dialect, in the listing (D-201). It is
  location, not identity: the id stays D-010's `path::name`, so an edit that moves a test
  moves no shard. Not on `test:start`: the listing already maps every id to its line, and
  a field on the stream would change D-009's golden and the worker protocol for no new
  fact. Vitest, type tests, Markdown samples and orchestrated tests get theirs from their
  own decisions.
- running a test by `file:line`. Running by id exists already
  (`--test-id-filter-file`); running by marker comes with markers.

## The grammar

The marker grammar is sigilmd's, reimplemented in PHP. sigilmd is its behavioral spec:
conformance runs the real Perl script against the same fixtures (`t/fixtures`) and
requires identical output. Perl is present on every CI runner, which is sigilmd's own
premise.

- Real markers have no space inside the comment: `<!--[[ test: id=... ]]-->`. In a
  docblock the bare form `[[ test: id=... ]]` is used. The bare form is not sigilmd's
  grammar, so sigilmd's fixtures do not test it; it gets fixtures of its own.
- `test:` and `run:` are the only marker names Crucible adds.
- On the first run a marker's closing `<!--/-->` is written if it is missing, as sigilmd
  does. That is the only write outside a marker body.

## Git flow

The repository runs two lines at once:

- `main` — the v2 line. It carries 2.0 and every later decision. Until 2.0 is stable it
  ships as pre-releases (for example `2.0.0-beta.N`), tagged on `main`.
- `v1` — the maintenance line: the 1.x engine with fixes only, released in the 1.5.x series.
  `1.x` is an alias of `v1` for existing references. v1.5.1 (2026-11-30) is its first release.
- `feature/*` — one decision per branch, merged to `main` behind green CI.

`cruciblephp/phpstan-crucible` follows the same split: `v1` is the 1.0.x maintenance line
(1.0.1, 2026-11-30) and `main` is the 2.0 line, also published as `v2`.

A fix that belongs to both lines lands on `v1` first and is carried to `main`. Push, wait for
CI on that exact commit, then tag. Never rewrite a published tag.

## Non-goals

- **Not a documentation site.** Pages stay Markdown in the repository. Crucible runs and
  stamps them; any site tool renders them.
- **Not snapshot testing.** No command records or refreshes expected output. A changed
  `text` block is a decision a person makes.
- **Not a notebook.** Samples do not share state or run in order. Each one is a program
  a reader can copy.
- **Not a coverage claim.** A binding says which code a page documents, for selection
  and the fingerprint. It does not say the page covers that code.
- **Not a history store.** A page keeps the changelog its retention rule allows. Full
  history belongs to git and the optional run log.
- **No test code in production classes.** The expectation Vitest's in-source tests
  create; D-014 stands, and markers are the link instead.
- **Not a substitute for a fresh run.** Reused results speed up the loop; a release is
  proved by a fresh run.
- **Not automatic deletion.** Redundancy findings are suggestions; a person removes tests.
- **Not a wrapper.** Orchestration runs the real binary for a suite that depends on it;
  it does not replace the engine, and engine features are not emulated on top of it.
- **Not a replacement for test files.** Anything that boots an application or needs more
  than one program stays in `tests/`.

## Built: foreign names, the run order and analysis

The owner's review of D-200 on 2026-11-30 gave this shape, and it is built: DESIGN.md D-202 to
D-207, and `cruciblephp/phpstan-crucible` on its `main` line (also published as `v2`). What
follows is the shape; each entry holds the measurements. The v2 tree is `main`; the fixes it
found that belong to 1.x went back to the `v1` line as 1.5.1, and phpstan-crucible's trait
coverage fix shipped as 1.0.1 on its `v1` line.

- **One source.** `crucible.php` is the only place a declaration is written:
  `->phpunitCompatibility()` and `->mockeryCompatibility()`. Pest's functions need none: a
  `.pest.php` file declares its vocabulary itself, which the pest, crucible and inline dialects
  share (D-207).
- **One rule for every alias map.** A name already loaded refuses the whole map, so nothing is
  half-aliased; beside an installed Mockery the declaration is refused, and the doctor says so
  first. One `ForeignNames` case per declaration, asked by every reader (D-202).
- **Pest held back before boot.** The `crucible` script marks the `files` of Pest's family
  (pestphp/pest, pestphp/pest-plugin, and every package that requires one of them) as loaded in
  Composer's guard before the autoloader; the plugins load after Crucible's vocabulary. Proven
  on Pest 5.3.7 with its Laravel plugin, serial and `--parallel 2`, through plain
  `vendor/bin/crucible`, where 1.5.0 refused (D-203).
- **Checks before the tests.** Command gates and checks run right after `run:start`; the
  existing stop options decide whether a failure ends the run there ("Tests not run: N"). A
  check that reads what this run's tests produce declares it and runs after them (D-204).
- **The cache prepared.** A cache another Crucible version wrote is flushed; every run writes
  `declared-names.json`, the declarations and each one's map, before its checks (D-205).
- **Analysis follows the declarations.** PHPStan's bootstrap aliases only what that file
  declares; with no file, D-049's loadability rule stands (D-206).
- **phpstan-crucible.** Its data paths default to `auto`, Crucible's cache where Crucible is;
  a missing, unreadable or stale source is one error per analysis, never a silent rule; and
  `ForeignNameRule` reports a declared foreign name with the class to import and an undeclared
  one with the line to add. PHPStan refuses an error in a file that does not exist, so a
  missing source is reported on `composer.json`.

Measured on the panel copy (3,583 tests, `--parallel 4`, one run each): 1.5.0 112.3 s, the v2
series 120.2 s, every test passing in both. Its 12 checks took about 10 s before the tests
where they took about 7 s after them in 1.5.0; PHPStan's share was 2.8 s, with its result cache
invalidated by the new vendor. One run each does not separate the difference from noise.

Not built: a Markdown sample loading no foreign names waits for Markdown tests themselves, and
the panel's own `PhpstanCheck` declaring that it reads coverage is the panel's change.

## Open decisions

Each needs the owner's ruling before code; what is known so far is written here, not only
in a conversation.

### Checks beside the tests

D-204 runs checks before the tests, one after another. On the panel copy its 12 checks took
about 10 s of a 120 s run, the longest 2.8 s (PHPStan). Running them at the same time as each
other, or beside the tests and cancelling what a failure reaches, would save up to that 10 s
on a green run; it costs CPU the tests' workers use, and a cancelled test half-run. One run
measured it; to decide: whether to build either, after several runs separate it from noise.

### The namespace

`LucianoPereira\Crucible` names a person while the organization is `cruciblephp`, and every
import this release adds would read `use function Crucible\Pest\{it, expect};` under
`Crucible\`. A rename now costs one more mechanical rewrite of every Crucible import;
later it costs another major.

### Feedback (owner, 2026-11-30: "ver 2 should have better feedback overall")

What exists: the views (`--view=map`, the default on a terminal that can redraw: one cell per
test, Time, Tests and Legend panels and one progress bar; `console`, the dots, in CI and pipes;
`testdox`; `teamcity`), the NDJSON event stream (`--log-events-json`) and `--with-telemetry`.

What was missing on 2026-11-30, seen from outside a run: another session's run, redirected to a
file, showed 108 dots and nothing else; no count against the total, no time left, no "waiting
for discovery", and no way to ask a running Crucible what it is doing. The result cache already
holds each test's last duration, which is what a time-left estimate would need.

To decide: what a run reports, where (the terminal, a status file, the event stream, a socket
or MCP, below), and how often; whether the dots view gains a count and a time left.

### Agents: verify what you touch (owner, 2026-11-30)

The owner's words: "and agents mcp or integration", then "the idea is avoid waste too much
time on test already green … if you modify single element test only that is green the full
run should not be so slow … do test verify what you touch and also phpstan integration".

The aim is an agent's loop that costs seconds, not minutes. What was seen: an agent writes the
code, then adds many tests, some of which add nothing, then runs the whole suite for several
minutes. That run proves again passes that nothing could have changed. The pattern wanted is
change, then test and verify what was touched, with a full run that stays fast because
unchanged green results are reused.

Built, and serving that loop:

- `--changed`, `--dirty` and `--related` narrow a run to a diff (D-036).
- `crucible path:line`, `--list-tests-json` (D-201) and `--run-test-id`.
- The event stream (`--log-events-json`).
- `->command()` runs PHPStan as a check inside a run, on the whole project (D-072).

Proposed above, not built:

- The result cache ("Run only when conditions change"). After a change to one test, a full run
  runs that test and reuses every pass whose world did not change. This is the larger saving.
- `crucible redundant`, which reports the tests that add nothing.

Missing:

- **One step for "verify what I touched".** Today it is two commands: the tests selected by the
  change, and PHPStan on the whole project or on files named by hand. There is no single
  verdict. The run order above gives it one: a `--dirty` run checks statically first, then runs
  the tests the change selects. Narrowing PHPStan to the touched files would miss errors the
  change causes in the files that call them; PHPStan's own result cache already re-analyses
  only changed files and their dependents. Not measured on a real project.
- **Knowing another run is active.** On 2026-11-30 two agent sessions on one machine shared the
  panel's tests, MySQL and services, and only messages between them kept their full runs apart.

To decide: the shape of "verify what I touched" (an option such as `--dirty` with the PHPStan
check, or a command of its own); whether PHPStan's paths follow the selection or the project;
whether the result cache comes first, since it is the larger saving; and whether this is offered
through an MCP server (`crucible mcp`) or through the CLI and its JSON, which an agent already
runs.

## Gate

### 2.0

1. Run `crucible migrate-names` on a Laravel app's suite: alone it lists each file and line
   and writes nothing; `--auto-fix` rewrites the project's own PHPUnit and Mockery names;
   `--revert` restores them byte for byte. `crucible doctor` reports nothing after it, and
   one `use PHPUnit\…;` put back in `tests/` is a problem again.
2. Run the rewritten suite on the engine with `->phpunitCompatibility()`, no real PHPUnit
   or Pest installed and no vendor change, the browser tier on: the same outcomes as on
   1.x before the rewrite. Remove the declaration and see the named configuration error,
   not "class not found".
3. Run it with real PHPUnit installed: D-196's migration mode, unchanged
   (`LaravelMigrationTest`).
4. See the run header name the declaration; `stubs/phpunit.php` still passes its drift
   test against the one map.
5. `--list-tests-json` lists every test with its id and `file:line` in every PHP dialect;
   `--list-tests` and `--list-tests-xml` are unchanged in `conformance:cli` (D-135); a test
   runs by its `file:line`.

### Each later decision

1. Markdown tests: run Hallmark's README and `docs/` as Markdown tests and match what
   `DocsSamplesTest` reports today: the same samples, the same skips, the same failure
   when an output block is edited.
2. Markers: turn two of Hallmark's `not run` comments into markers, one in a page and one
   in a docblock. Rename the target test and see the hard error.
3. Stamps: stamp a page through a failing and then a passing run; rerun and get a
   byte-identical page; rerun on another PHP version and see nothing written. A page with
   no binding is a hard error.
4. Stamps: edit a bound source file without restamping and see `--docs --check` fail.
5. JavaScript samples: once their output is defined, run one `vue` sample through a real
   Vitest project and fold it into the same stamp; remove Vitest and see the sample
   error, not skip.
6. Orchestration: run a Laravel app's feature suite orchestrated on real PHPUnit beside an
   engine suite: one tally, one exit code, with no alias, stand-in class or vendor change.
   Pass a selection of files through the binary. Remove the binary and see an errored
   test.
7. Result cache: run a suite twice with no change and see every pass reused and counted as
   reused; change one dependency and see exactly its tests run; run `--fresh` and see
   everything run. Then the false greens: edit a file an `->impactRule()` routes to the
   browser group and see the browser tests run; edit a JSON fixture a test reads by path
   and see that test run, or reported as uncacheable.
8. Redundant tests: run `crucible redundant` on a real suite and check every finding by
   hand. It passes when the hand check rejects no "subsumed" finding.
9. Editor packages: drive one run from VS Code and one from Neovim on the same stream.
10. Grammar: run sigilmd's fixtures through the PHP grammar against the Perl script, and
    the bare docblock form's own fixtures.
11. **The gate itself.** Rename a marker target, edit an output block, edit a bound source,
    remove Vitest, and rerun a page: each failure names the sample id, the line and the next
    command, and each fix makes it pass. A check that can no longer fail is a test failure,
    not a green.

Each decision writes its `D-xxx` after its gate; only then code.
