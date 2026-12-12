# Crucible PHP — the manual

Crucible is an independent test framework for PHP 8.3+ whose observable behavior targets
drop-in compatibility with PHPUnit 13 suites.

Every code sample in this manual comes from [`examples/`](examples) or from Crucible's own
source, and both are **executed by the test suite**. An example that stopped working would turn
the suite red, so nothing here can quietly drift out of date.

- [`HELP.md`](HELP.md) — every command-line option
- [`RELEASE.md`](RELEASE.md) — what shipped, traced to its decision record
- [`DESIGN.md`](DESIGN.md) — why each thing is the way it is
- [`ORACLES.md`](ORACLES.md) — the real installs some tests run against

---

## Contents

1. [Install and first run](#1-install-and-first-run)
2. [Configuration](#2-configuration)
3. [Writing tests](#3-writing-tests) — the three dialects
4. [Assertions and `expect()`](#4-assertions-and-expect)
5. [Datasets](#5-datasets)
6. [Test doubles](#6-test-doubles)
7. [Architecture rules](#7-architecture-rules)
8. [The developer loop](#8-the-developer-loop) — watch, impact selection, retrigger
9. [Coverage](#9-coverage)
10. [Browser testing](#10-browser-testing)
11. [Mutation testing](#11-mutation-testing)
12. [JavaScript suites](#12-javascript-suites)
13. [Reporting and CI](#13-reporting-and-ci)
14. [Migrating from PHPUnit](#14-migrating-from-phpunit)
15. [The command itself](#15-the-command-itself) — the manual, PDF, shell completion

---

## 1. Install and first run

```bash
composer require --dev cruciblephp/crucible
./vendor/bin/crucible --init      # writes a crucible.php
./vendor/bin/crucible
```

Crucible needs **PHP 8.3+** and `ext-mbstring`. Nothing else at runtime — coverage extensions
are optional and only needed when you ask for coverage. PHP 8.6 is exercised as an experimental
target in CI; the supported floor remains 8.3.

If the project already has a `phpunit.xml`, don't hand-write the configuration:

```bash
./vendor/bin/crucible migrate-config
```

This is the one place Crucible reads XML, and it never silently drops a setting it did not
understand — anything it cannot translate is reported.

---

## 2. Configuration

Configuration is typed PHP in `crucible.php`, not XML. Your editor completes it and PHPStan
checks it.

```php
<?php

use LucianoPereira\Crucible\Configuration\Crucible;

return Crucible::configure()
    ->bootstrap('vendor/autoload.php')
    ->testSuite('unit', 'tests/Unit')
    ->testSuite('feature', 'tests/Feature')
    ->source(include: ['src']);
```

Return the builder as it is. Crucible calls `->build()` for you, which is why
`crucible init` and `crucible migrate-config` write the file without it. Calling it yourself
does no harm.

`->source()` says which directories hold **the code you own**, and three features read it:

- coverage reports on it;
- architecture rules treat it as the whole world (see §7);
- inline tests are looked for in it (see §3).

So adding a directory to make an architecture rule see it also lets Crucible find any
`#[Check]` or `@crucible` test written there. That's usually what you want, but it is worth
knowing.

Some settings worth knowing early:

| Call | What it does |
|---|---|
| `->strict()` | Turn on every fail-on switch at once |
| `->executionOrder(ExecutionOrder::Defects)` | Failures first on every run |
| `->retries(2, Backoff::Exponential)` | Re-run failures; a pass on retry is **flaky**, not a pass |
| `->watchdog(600)` | Terminate a worker that reports nothing for this many seconds; `0` turns it off (default 600) |
| `->quarantine('tests/Flaky.php::sometimes')` | A known-flaky test whose failure does not affect the exit code |
| `->aroundEachTest(...)` | Wrap every test in a callable, in the process that runs it (see §14) |
| `->impactRule('resources/js', ['browser'])` | Files the dependency graph cannot reach (see §8) |
| `->environmentFile('.env.testing')` | A file the application loads whose change widens impact/watch; Crucible never reads or creates it (see §8) |
| `->browser(enabled: true)` | The browser tier (see §10) |
| `->javascript('resources/js')` | Fold a JavaScript suite into the same run (see §12) |

A CLI option always beats the same setting here.

### Environment and PHP settings

`->ini()`, `->constant()` and `->env()` configure the process the suite runs in. They apply
**before** the bootstrap — INI, constants, environment, then the bootstrap — as PHPUnit's
`<php><ini>`, `<const>` and `<env>` do:

```php
return Crucible::configure()
    ->ini('memory_limit', '512M')
    ->constant('APP_DEBUG', false)
    ->env('APP_ENV', 'test')
    ->bootstrap('tests/bootstrap.php');
```

That order is what a Symfony bootstrap needs: `Dotenv::bootEnv()` in `tests/bootstrap.php` reads
the configured `APP_ENV` instead of loading `.env.dev`. `->env()` keeps a value the environment
already defines unless `force: true`, and never writes `$_SERVER`; `->constant()` defines the
constant before the bootstrap, so a bootstrap that `define()`s the same name finds it already
defined and should guard its own write with `defined()`.

---

## 3. Writing tests

Three dialects, mixed freely in one suite and one run. There is no mode to switch.

| What you're testing | Dialect |
|---|---|
| Pure functions and value objects | inline: `#[Check]` rows and `@crucible` doctests on the code itself |
| Anything that needs the framework (container, database, HTTP) | PHPUnit or Pest files with your app's `TestCase` |
| Module boundaries | `arch()` rules (§7) |

### The PHPUnit dialect — the drop-in one

A suite written for PHPUnit runs unchanged.
[`examples/01-phpunit-dialect`](examples/01-phpunit-dialect/CalculatorTest.php):

```php
final class CalculatorTest extends TestCase
{
    public function testAddsTwoNumbers(): void
    {
        $this->assertSame(4, 2 + 2);
    }
}
```

Attributes come from `LucianoPereira\Crucible\Attributes\*`, and when `crucible.php` declares
`->phpunitCompatibility()` `PHPUnit\Framework\*` resolves too — which is what makes an existing
suite run with `composer remove phpunit/phpunit` and that one line. The names are never claimed
without the declaration (D-200): a file that needs one stops discovery with the line to add.

```
Class "PHPUnit\Framework\TestCase" not found, loading tests/Feature/ExampleTest.php (at vendor/laravel/framework/src/Illuminate/Foundation/Testing/TestCase.php:12).
Crucible answers that name only when crucible.php declares ->phpunitCompatibility().
```

`->mockeryCompatibility()` does the same for Mockery's names (D-060), for a suite that uses
them without `mockery/mockery` installed. Beside an installed Mockery the run refuses it and
says so: the real package already answers those names, and Crucible never masks it (D-202).

`#[Depends]` passes a return value along, and skips rather than fails when its dependency
did not pass. An unmet dependency reports as **untested**, not as a defect — Crucible keeps
"this did not run" separate from "this is broken".

### The Pest dialect — the expressive one

`*.pest.php` files run natively.
[`examples/02-pest-dialect`](examples/02-pest-dialect/basics.pest.php):

```php
test('a test is a description and a closure', function (): void {
    expect(2 + 2)->toBe(4);
});

it('rounds up', function (): void {
    expect((int) ceil(1.2))->toBe(2);
});

describe('expectations', function (): void {
    it('chains', function (): void {
        expect('crucible')->toBeString()->toHaveLength(8)->toStartWith('cru');
    });
});
```

Hooks are `beforeEach` / `afterEach` / `beforeAll` / `afterAll`, and a `Pest.php` beside or
above a file applies to everything beneath it.

A test file can be written in Markdown (D-208): `*.crucible.md` is the crucible dialect, the
same vocabulary, with prose around its code. Its `php` blocks are the code, in order, as one
file, so a `uses()` in the first binds the tests in the last; every other block, a `text` one
included, is prose. A test is located at its line in the `.md`, so `--list-tests-json` and
`crucible tests/Feature/Orders.crucible.md:24` point into the Markdown, and `__DIR__` is the
`.md`'s own directory:

````md
# Orders

A paid order cannot be cancelled.

```php
it('refuses to cancel a paid order', function (): void {
    expect(Order::paid()->cancel(...))->toThrow(OrderPaid::class);
});
```
````

A document may hold more than one test file (D-211). A heading with its own code is a test
file; a fence whose first non-blank line is `/** @file Name */` opens another under the same
heading, and a fence without one continues the open file. Each test file compiles on its own,
so its `uses()` and prologue are its own, while definitions — functions, classes — are shared
by the files after it in document order. The document runs as one worker: its `beforeAll`
hooks run in document order, its `afterAll` hooks after the last test, and its top-level
variables do not cross files. A one-file document keeps the id it always had; with several,
the id carries the anchor — `tests/Cart.crucible.md#totals::adds` — and so does the snapshot
name. A heading slug or an `@file` name is the anchor, with `-2`, `-3` on a repeat.

````md
# Cart

## Totals

```php
test('adds the lines', function (): void { /* ... */ });
```

## Discounts

```php
test('applies the code', function (): void { /* ... */ });
```
````

A directory's scope can be written in Markdown too (D-210): a `crucible.md` there is what a
`Pest.php` there would be, its `php` blocks the code. It is named `crucible.md`, not
`*.crucible.md`, so discovery never takes it for a test file. A directory holds one scope: with
both a `Pest.php` and a `crucible.md`, the run refuses it by name.

````md
# The suite's scope

Every feature test boots the application.

```php
uses(Tests\TestCase::class)->in('Feature');
```
````

Crucible runs beside an installed Pest. Pest ships `test()`, `it()` and `expect()` through
Composer's `files` autoload, so they would exist before any Crucible code runs, and PHP has no
`function_alias()`: redeclaring one is an uncatchable fatal. So they are never loaded. Before it
requires the autoloader, `vendor/bin/crucible` marks the `files` entries of Pest and its plugins
as already loaded in Composer's own guard (D-203): Pest's globals are never defined, and every
one of its classes stays autoloadable. Workers, `php artisan test` and `compat-check` start
through the same script, so nothing else is needed.

The plugins' files load later, once the dialect has declared Crucible's own `test()`,
`expect()` and friends. That matters: `pestphp/pest-plugin-laravel` calls `expect()->extend()`
while it loads, and its helpers (`get()`, `actingAs()`, …) call `test()` with no arguments to
reach the running test. Both land on Crucible.

Pest brings PHPUnit with it, so a Pest project also needs `->phpunitCompatibility()` in
`crucible.php` to declare the PHPUnit-namespace aliases. With it, Crucible runs a Pest suite
while Pest is still installed — which is what `compat-check` needs, since comparing two engines
requires both of them present. A process not started through `vendor/bin/crucible` can still
hold Pest back with the older prelude, `php -d
auto_prepend_file=vendor/cruciblephp/crucible/src/Dialect/Pest/vocabulary-prelude.php`.

### The inline dialect

Tests that live in the code they test. There are three forms.

**`check()`** is a nameless test. The name comes from the source line:

```php
check(fn () => expect(strtoupper('a'))->toBe('A'));
```

**`#[Check]`** puts input and output rows on a function or method, from
`src/Reporting/PrettyName.php`:

```php
#[Check(['tests/unit/Runner/SchedulerTest.php'], returns: 'Scheduler')]
#[Check(['Test.php'], returns: 'Test', name: 'a file just called Test keeps its name')]
public static function ofFile(string $file): string
```

- `args` are positional, or named by parameter (string keys).
- `returns` is compared the way `toEqual()` compares, and `returns: null` is a real claim.
- `throws` expects that exception class instead.
- With neither, the row only claims the call finishes without throwing.
- Repeat the attribute for more rows. A row without `name:` is called `check 1`, `check 2`, …
- The method may be private. For an instance method Crucible makes a fresh object per row, so
  the class needs a constructor that takes no arguments; otherwise check a static factory.

Attribute arguments must be constant expressions. Anything that needs computing belongs in a
doctest or a test file.

**`@crucible` doctests** are one expression per docblock line, from `src/Test/TestId.php`:

```php
/**
 * @crucible expect(TestId::fromString('a.php::sums#row 1')?->dataset)->toBe('row 1')
 * @crucible expect(TestId::fromString('no separator'))->toBeNull()
 */
public static function fromString(string $id): ?self
```

The expression is compiled in the file's namespace, but the file's `use` imports don't apply to
it, so write names relative to that namespace or fully qualified. Other `@crucible-…` tags, such
as `@crucible-equivalent`, are not doctests. `crucible lint-inline` type-checks doctests with
PHPStan.

How they're found and named:

- Crucible looks for inline tests in `->source()`, and only loads a file that contains a
  `#[Check]` or a `@crucible` line.
- A row's id is `path/File.php::Class::method#<name>`; a doctest's is `…#crucible 1`, `#crucible 2`.
- Inline tests don't run inside a `TestCase`, so no application is booted for them. Use them for
  pure code, and keep code that needs the container in a test file.
- A library can carry `#[Check]` without making Crucible a dependency of its users. PHP only looks
  for an attribute's class when something reads the attribute, so the class runs fine where
  Crucible isn't installed. Doctests are comments, so they never need it.

### Where the Pest dialect differs from Pest

The goal is that a Pest suite gets Pest's answers. Probe 28 holds the matchers to that, cell by
cell. These are the known differences:

| What | Pest | Crucible |
|---|---|---|
| `toThrow()` with an interface, e.g. `toThrow(Throwable::class)` | reads the interface name as a message fragment, so it fails, and `not->toThrow(Throwable::class)` passes, even when an exception was thrown | matches the interface as a type. `->quirks(Quirk::ThrowInterfaceAsMessage)` in `crucible.php` restores Pest's reading (`LucianoPereira\Crucible\Configuration\Quirk`) |
| Arch rules with `->not` | `->not->toUse(...)` | no `not` on arch rules: state the allowed set with `toOnlyUse()`, or use `toUseNothing()` / `toBeUsedInNothing()` |
| A plugin's custom expectation typed with Pest's own class, like pest-plugin-laravel's `toBeCollection()` | works | fails when used: its closure declares `Pest\Expectation` as the return type, and Crucible can't pretend to be that class without hiding the real one |
| A message given to `expect()`, as in `expect($total, 'the cart total')->toBe(3)` | `expect()` takes one argument, so the message is dropped | the message is shown on a failure of any matcher on that value that has no message of its own. A matcher's own message, `->toBe(3, 'the cart total')`, works in both |

Only one of these is Pest giving a wrong answer. `toThrow()` contradicts itself: for the same
thrown `InvalidArgumentException`, `toThrow(InvalidArgumentException::class)` passes and so does
`not->toThrow(Throwable::class)`. That's why Crucible corrects it by default, and why the quirk
exists for a suite that depends on the old answer.

---

## 4. Assertions and `expect()`

The PHPUnit dialect has the assertion surface you already know: `assertSame`,
`assertEquals`, `assertStringContainsString`, the JSON family, `assertMatchesFormat`, and so
on. All of it — every one of PHPUnit 13's 176 `assert*` methods, including the XML family,
the `assertArrays*` comparisons, the `IgnoringWhitespace` variants and the
`assertContainsNotOnly*` negations. Each is checked against the real PHPUnit case by case,
in both directions, so a method that exists here behaves the way your suite already expects
(`conformance/fixtures/19-assertion-tail`).

`expect()` is the fluent surface, available in every dialect:

```php
expect([1, 2, 3])
    ->toBeArray()
    ->not->toBeEmpty()
    ->toContain(2);
```

Two things to know:

**`not` negates the rest of the chain**, not just the next call.

**Naming a key narrows the expectation to that value.** This is the one that catches people:

```php
expect($user)
    ->name->toBe('Ada')                    // the expectation is now 'Ada'
    ->and($user['roles'])->toHaveCount(2); // ->and() starts again
```

Writing `->name->toBe('Ada')->roles->toHaveCount(2)` fails, because after `->name` there is
no `roles` on the string `'Ada'`. That example is in the suite precisely because the first
draft of this manual got it wrong.

### Shapes

A DTO's export, a JSON response, a `validated()` array: the keys and their types are what drift.
[`examples/05-shapes`](examples/05-shapes/shapes.pest.php) states the shape once, as a PHPStan
type string:

```php
expect($user)->toMatchShape('array{id: positive-int, email: non-empty-string, tags: list<string>}');
```

Crucible checks the value when the test runs and names the first place it stops fitting —
`$.email: expected non-empty-string, got ''`. PHPStan, with Crucible's extension, then knows
the shape: after that line `$user['tags']` is `list<string>`. `$this->assertMatchesShape($type,
$value)` is the PHPUnit-dialect spelling. The reading follows PHPStan's: a shape allows keys it
does not name, and class names in the string are fully qualified. It is for structure whose
values vary; for exact values, `toMatchArray()` says more.

---

## 5. Datasets

One test per row, each row named in the output, so a failing row identifies itself.

```php
it('uppercases', function (string $input, string $expected): void {
    expect(strtoupper($input))->toBe($expected);
})->with([
    'lowercase' => ['crucible', 'CRUCIBLE'],
    'mixed'     => ['CrUcIbLe', 'CRUCIBLE'],
]);
```

Two `->with()` calls multiply — the Cartesian product, not a zip. In the PHPUnit dialect the
same thing is `#[DataProvider]`, expanded at discovery time.

With Crucible's PHPStan extension, a row the test cannot take is reported before anything runs:
`['1', 2, 3]` for `function (int $a, int $b, int $sum)`, or a row with too few values. The same
check covers `#[TestWith]`, `#[TestWithJson]`, `#[Check(args:, returns:)]` and `table()`.

Property tests draw their data from generators, and `Gen::of()` draws from a type string — the
same grammar as `toMatchShape()`, so a failing case shrinks to the smallest value the type allows:

```php
property(
    'draws data from the same type',
    Gen::of('array{id: positive-int, email: non-empty-string, tags: list<string>}'),
    fn (array $input) => expect(exportUser($input['id'], $input['email'], $input['tags']))
        ->toMatchShape('array{id: positive-int, email: non-empty-string, tags: list<string>}'),
);
```

---

## 6. Test doubles

[`examples/03-doubles`](examples/03-doubles/PaymentsTest.php). A **stub** answers questions;
a **mock** also carries expectations about how it is called, verified at the end of the test
whether or not you remember to check.

```php
$gateway = $this->createStub(Gateway::class);
$gateway->method('charge')->willReturn(true);

$gateway = $this->createMock(Gateway::class);
$gateway->expects($this->once())->method('charge')->with(500)->willReturn(true);
```

Unconfigured methods return their type's default rather than null, so a partially configured
double stays usable. `createPartialMock` and `getMockBuilder()->onlyMethods([...])` leave
unlisted methods running real code.

Mockery works too, unchanged, if the project already uses it.

---

## 7. Architecture rules

[`examples/04-architecture`](examples/04-architecture/rules.pest.php). A rule states the
shape the code must keep and fails like any other test when it drifts.

```php
arch('the domain stays pure')
    ->expect('App\Domain')
    ->toOnlyUse('App\Domain')
    ->ignoring('App\Domain\Support');
```

**Targeting.** A bare namespace is a prefix. `*` matches within one namespace segment, `**`
across segments, and an exact class name targets one class. `ignoring()` subtracts with the
same grammar.

**The universe** is the configured `->source()`, so vendor and tests are outside every rule
without anyone remembering to exclude them.

**Dependency rules** — `toUse`, `toOnlyUse`, `toUseNothing`, `toOnlyBeUsedIn` — consider only
references into your own source. PHP built-ins and vendor packages are ignored, because
otherwise every rule would need a whitelist of `Closure` and `ReflectionClass` before it said
anything. `toOnlyBeUsedIn` is the inverse rule, and the one that catches a boundary crossed
from the far side, where the offending file is not the file the rule is about.

"Your own source" means classes that exist. A reference to a class nobody has written yet,
say `Modules\Chat\Missing`, is not a dependency on anything, so `toOnlyUse()` stays green until
that class appears. If a rule is green while you can see the reference, check that the class
exists.

**There is no `not`.** Arch rules state what is allowed rather than what is forbidden: use
`toOnlyUse()` for the allowed set, and `toUseNothing()` or `toBeUsedInNothing()` for none.

**Shape rules**: `toUseStrictTypes`, `toBeFinal`, `toBeReadonly`, `toBeAbstract`,
`toBeInterfaces`, `toExtend`, `toImplement`, `toHaveSuffix`.

A rule matching **no class** fails, as does a rule stating no expectation. A renamed
namespace must not leave a green test enforcing nothing.

---

## 8. The developer loop

### Watch

```bash
crucible --watch
```

Re-runs the affected tests on every change. `q` quits, `a` runs everything, `f` runs just the
failures. The failed set is **sticky**: while anything is red it rides along on every
subsequent run, and one full-suite run confirms the recovery before the session is called
green again.

### Selecting by what changed

```bash
crucible --changed          # vs HEAD
crucible --changed=main     # vs a ref
crucible --dirty            # uncommitted work: staged, unstaged and untracked
crucible --related src/Cart.php
crucible --last-failed      # what failed or errored in the last recorded run
```

`--last-failed` reads the result cache's most recent outcome per test. With no failed test in
the selection it runs the full selection, as the JavaScript runner does; it needs the result
cache, so `--do-not-cache-result` refuses it rather than silently ignoring it. The JavaScript
suites receive their own `--last-failed` at the same time.

A test is selected when the transitive closure of the file declaring it intersects the
change set. A deletion, a change to `composer.json`/`composer.lock`, the configuration file
Crucible loaded, its bootstrap, or a file either of them requires widens back to the full
suite rather than risking a test that silently did not run.

A project can also name a file the application loads with `->environmentFile('path')` —
`.env.testing` for Laravel, `.env.test` for Symfony, or any other file. A change to it
widens the same way, and watch names it too. The declaration is a trigger, not a loader:
Crucible does not read, parse or create the file. Use `->env()` for values, including the
destructive-test guard.

Everything else the graph cannot reach is **named, not guessed at**. A changed non-PHP file
that no impact rule claims — and a changed PHP file no test's closure reaches — selects
nothing: the run prints what it could not account for, says “No tests are affected by the
given changes”, and exits 0. That is the CLI rule. **Watch mode is deliberately broader**:
there, a changed file outside every dependency graph widens to a full run, because a watcher
that left the screen green after an unclassifiable edit would prove nothing.

### Files the graph cannot reach

The dependency graph resolves **class references**. Anything reached by convention — an
asset, a Blade template, a translation file — is invisible to it, whatever its extension.
Declare those:

```php
->impactRule('resources/js',   ['browser'])
->impactRule('resources/lang', ['i18n'])
```

Rules are **additive**: they can add groups to a selection, never remove them, so a missing
rule is never worse than having none. A rule naming a group no test carries is reported
rather than silently doing nothing.

A file the application loads as environment is different: it widens to the full suite, not
to named groups. Declare it with `->environmentFile('path')`.

### Letting a build tool drive

Optionally, whoever already knows what changed can push a change set into a running watch
session:

```php
->retrigger()   // off by default
```

Watch then publishes a `.crucible.hot` file holding a loopback URL and token; its presence is
the liveness signal. [`integration/`](integration/README.md) ships a dependency-free Vite
plugin and a Node helper, plus the wire format so any producer — a build step, a git hook,
`curl` — can speak it.

---

## 9. Coverage

```bash
crucible --coverage
crucible --coverage-html build/coverage
crucible --coverage-clover build/clover.xml
```

Needs **pcov** (fast, line coverage) or **xdebug** (slower, also branch coverage via
`--coverage-branch`). Keep the extension out of your `php.ini` and load it only when asked,
so normal runs stay at full speed.

Each file's row lists the lines no test ran, as runs: `12..18, 30`. A score is floored at two
places and never rounded up, as PHPUnit prints it, so 99.996% reads `99.99%` and fails `--min=100`.

```bash
crucible --coverage --coverage-target modules/Auth --min=100
```

`--coverage-target` judges only the files under a path: the rows, the total and the floor. The
coverage caches still record everything the run collected, so impact selection and `mutate` see
the whole picture.

A target can carry a name, and a name can carry its own floor. With `Name=path`, `--min` still
falls back for every named target, so a strong module is held to 100 while the rest climb to 50:

```bash
crucible --coverage-target Auth=modules/Auth --coverage-target Billing=modules/Billing \
         --coverage-min Auth:100 --min=50
```

`--coverage-min` (alias `--mins`) is repeatable, takes `Name:pct` or `Name1,Name2:pct`, and
accepts `@file` for one floor per line; blank lines and `#` comments are ignored. The floor on
the target in `crucible.php` wins over the option, and the option wins over `--min`:

```php
->coverageTarget('Auth', 'modules/Auth', min: 100)
```

A floor written on a path, an unknown target, an empty name or an empty percentage is refused
before anything runs: a floor that silently applies to nothing is worse than no floor. Every
target is judged on its own slice, so a passing pooled total cannot hide a module under its floor.

pcov 1.0.12, the version the distributions ship, works on every supported PHP from 1.1.5 on.
If a worker process is killed during a coverage run, its tests say which signal killed it and
which driver was loaded, so a crashing extension doesn't look like a crashing test. A worker
that cannot load the driver writes the reason and runs nothing, and every dispatched coverage
worker must leave its artifact: a missing one fails the run rather than judging a fraction of
the suite as though it were the whole.

---

## 10. Browser testing

```php
->browser(enabled: true)
```

```php
$page = visit('/checkout');

$page->assertSee('Total')
    ->click('Place order')
    ->waitForNetworkIdle()
    ->assertSee('Thank you');
```

Backed by Playwright. The server runs **inside the test process**, so whatever the test
faked is visible to the pages the browser loads.

`waitForNetworkIdle()` waits until the page stops talking — no request in flight for a
continuous quiet period — built on the browser's own request lifecycle rather than a sleep.

Framework awareness:

```php
$page->assertInertiaComponent('Users/Index')
    ->assertInertiaProp('users.0.name', 'Grace');

$page->wireClick('Add one')->assertWireSet('count', 1);
```

Inertia keeps its state in the client adapter and never updates `data-page` after a visit,
so Crucible records the library's own events from before the app boots. Livewire does the
opposite — it rewrites `wire:snapshot` in the DOM every round trip — so it needs no recorder.
Both were established by running the real packages, not by assuming they behave alike.

---

## 11. Mutation testing

```bash
crucible --coverage      # first, to know which tests cover which lines
crucible mutate
```

Changes one operator at a time and re-runs only the tests that cover that line. A mutant that
survives is a line your tests execute but do not actually check. The score is
killed ÷ covered.

A line that compiles to no code of its own, such as an attribute's arguments, a property
default or an inner line of an array literal, never appears in coverage, so its mutant runs
the tests of its method, or of the class outside any method. A line that could run and that
no test ran stays not covered. A line inside a `match` runs the tests of every line of that
`match`, because coverage marks an arm unrun whenever another arm matched, although its
condition was evaluated.

An escaped mutant is printed with the lines it changed, `-` before and `+` after, the moment it
is found. The report then lists the errored mutants with PHP's reason on one line, the
timed-out and not-covered ones, and the declared equivalents. A finished run leaves
`.crucible.cache/mutation-verdicts.ndjson` holding its own verdicts, one line per mutant.

Covering tests run **fastest first**, so the cheapest test gets the first chance at the kill.
An interrupted run resumes where it stopped. A mutant is judged again when its covering tests,
or any file they ran (fixtures included, vendor never), have changed since its verdict.
Coverage older than the source it maps is a lie, so a stale index warns rather than reporting
a confident wrong score.

Besides operators, a returned array literal loses one string key at a time: a survivor says no
test checks that the key is there — the gap `toMatchShape()` closes.

Some survivors cannot be killed: a change no test could observe. Declare them where they are,
with the reason, and they leave the score while staying in the report —
[`examples/06-equivalent-mutants`](examples/06-equivalent-mutants/InventoryTest.php):

```php
/**
 * @param list<string> $items
 *
 * @crucible-equivalent the loop returns before the bound matters
 */
public function first(array $items): ?string
{
    for ($i = 0; $i < count($items); $i++) {
        return $items[$i];
    }

    return null;
}

public function restock(int $count): int
{
    $this->log[] = 'restocked ' . ($count + 1); // crucible-equivalent-line the log wording is not behaviour

    return $count;
}
```

The reason follows a space or a colon (`@crucible-equivalent: <reason>`).
`// crucible-equivalent-start <reason>` … `// crucible-equivalent-end` marks a region. A marker
without a reason declares nothing, and a marker that covers no mutant is reported as stale.

---

## 12. JavaScript suites

```php
->javascript('resources/js')
// or, for a runner that speaks Vitest's command line and JSON report:
->javascript('scripts', binary: 'scripts/vc-test')
```

A normal `crucible` run then also runs the JavaScript suite and folds every JS test into the
same report, tally and exit code. The binary may be Vitest or any runner with Vitest's command
line and JSON report; Vitest itself is not required. Under `--changed` the JS suite narrows
through `vitest related`, letting Vitest's own module graph decide — Crucible orchestrates
rather than reimplementing a second dependency walk. A changed module inside one suite's root
is offered to the other suites too: a package boundary is not necessarily an import boundary,
and the runner decides whether any test there reaches it.

The suite is named `javascript`, unless `name:` says otherwise, and selected by that name.
`->vitest()` is the historical spelling: it is the same call and keeps the name `vitest`, so an
existing `crucible.php` and its `--testsuite vitest` do not move.

```bash
crucible --exclude-testsuite javascript       # the PHP tests alone
crucible --testsuite javascript               # the JS tests alone
crucible --filter Cart                        # PHP tests matching Cart; the JS suite is left out, and a line says so
crucible --testsuite unit,javascript --filter Cart   # both, filtered: the runner gets the pattern as its own
```

A sharded run forwards `--shard M/N` to the runner, so the JS suite is sharded with the PHP
suite instead of repeating whole in every shard. A crashed file, or a `beforeAll()` that throws,
is a failed `test file` event — not a silent pass — and a non-zero runner exit with an all-green
report becomes a failed suite event. A `js` or `ts` fence in a Markdown document belongs to this
suite; with no suite covering the document, discovery refuses it by name rather than letting the
page read green.

Test names and data-set names in the human-facing views make control characters visible:
a data set containing ESC prints as `\u{001B}`, matching PHPUnit 13.4.8, so a stray escape
cannot recolor a terminal or hide in a logfile.

---

## 13. Reporting and CI

| Want | Use |
|---|---|
| CI test results | `--log-junit build/junit.xml` |
| Machine-readable everything | `--log-events-json build/events.ndjson` |
| A human summary | `--log-markdown`, `--log-pdf` |
| Documentation view | `--testdox` |
| The slowest tests | `--profile` |
| Split across machines | `--shard 1/4` … `--shard 4/4` |

The NDJSON event stream is the contract: one versioned event per line, unbuffered. Every
reporter is a listener over it, and so can yours be.

Sharding is hash-stable — adding or removing tests never moves the others between shards.

### PHPStan

Crucible's own PHPStan extension needs no wiring with `phpstan/extension-installer`: Crucible
declares it, and the installer loads it. Without the installer, `crucible phpstan-init` writes the
one include line. It covers what a migrated suite had from phpstan-phpunit and pest-plugin-phpstan
— assertions narrow, `expect()` is generic and its type matchers narrow the chain, `$this` is typed
in Pest closures — held line by line against both by probe 30. `crucible doctor` reports the common
friction: either of those two extensions still installed (they duplicate this one), the extension
wired twice, and the PHPStan version floor. And some things neither does:

- after `expect($x)->toBeString();` the variable `$x` itself is a string, not only the chain;
- dataset rows, `#[TestWith]`, `#[TestWithJson]`, `#[Check]` and `table()` rows are checked
  against the parameters they feed;
- `toMatchShape()` narrows to its type string, and `Gen::of()` produces it.

In a Pest file, a property a `beforeEach` sets on `$this` keeps the type it was given in that
file's tests: after `$this->user = User::factory()->create();`, `$this->user` is a `User`. A
property nothing sets is `mixed`, never an "undefined property" error. Both answers are
pest-plugin-phpstan's.

PHPStan does not read an `@param` docblock on a closure, wherever it is written (measured on
PHPStan 2.2; pest-plugin-phpstan reports the same). To narrow a dataset parameter beyond its
native type, put a `/** @var array<string, mixed> $payload */` line inside the closure's body,
above the first use.

A matcher narrows exactly as its assertion does: `toBeString()` is `assertIsString()`, and
`toBeList()` and `assertIsList()` both read a list of the value's elements. Narrowing stops where the
matchers stop being about the value: after `and()` or `json()`, and after a spread `each`
(`->each`, or `each()` without a callback), whose matchers are about the items. What the matchers
before that point proved still holds.

The crucible dialect's own globals — `check()`, `property()`, `table()` — are declared by a second
file, so a project with its own global `check()` is never read as Crucible's:

```yaml
includes:
    - vendor/cruciblephp/crucible/phpstan/crucible-dialect.neon
```

### Other analysers: the aliased PHPUnit names

`->phpunitCompatibility()` answers `PHPUnit\Framework\TestCase` and the rest of the incumbent's
names through run-time `class_alias()` — invisible to a static analyser, because analysis runs
no PHP. The package ships the declarations instead, one file, generated from the same alias map:

```toml
# mago.toml
[source]
includes = ["vendor/cruciblephp/crucible/stubs/phpunit.php"]
```

```xml
<!-- psalm.xml -->
<stubs>
    <stub name="vendor/cruciblephp/crucible/stubs/phpunit.php"/>
</stubs>
```

Each name is declared as a child of the Crucible class the alias answers, so the whole public API
is inherited and nothing is rendered by hand; the attributes keep their target flags, so
`#[Group('db')]` on a method parses as a valid usage of the aliased name. Two fidelity notes: the
declarations are children, not the aliases themselves — analysis only cares that the names resolve
with the right API — and `TodoStatus`, the one enum in the map, is declared as a copy because an
enum cannot extend; pass `#[Todo]`'s status under the Crucible name, which its parameter actually
takes.

PHPStan needs none of this: its analysis-time aliases load through the extension's bootstrap, and
a class both declared and aliased would collide. They follow what `crucible.php` declares, read
from the `.crucible.cache/declared-names.json` every run writes (D-206): a project that declares
nothing fails analysis on a PHPUnit-shaped class, as its run would. Before any run has written
the file, a name is aliased whenever the real package is not loadable.

### Other analysers: the tags on `Assert`

The extension above is PHPStan's. The narrowing knowledge is not: every narrowing assertion also
carries `@phpstan-assert`/`@psalm-assert` docblocks on `Assert` itself — one for each narrowing the
extension's own table gives (`assertIsString($x)` guarantees `is_string($x)`, so it carries
`string $actual`), plus the closed-resource and contains-only methods, named for what they prove —
so an analyser that cannot load a PHPStan extension reads the narrowing straight from the tags. With Mago, a suite that called `Assert::assertIsString($x)`
and then used `$x` as a string reported a type error before these tags existed; with them, it
narrows like PHPStan does.

PHPStan reads both sources and keeps the better answer: the extension's `array{}` precision on an
empty-list narrowing, for instance, survives the `list<mixed>` tag beside it — the black-box and
parity probes (probe 30) pin that line for line.

Nine narrowing methods stay extension-only because no portable tag can say what they prove without
lying or losing precision: `assertEmpty`/`assertNotEmpty` (`empty()` is not a type),
`assertNotSame` (`!==` against an expression), `assertCount`/`assertNotCount` (sized-array
knowledge), and the `assertArrayHasKey`/`assertObjectHasProperty` families (has-offset,
property-exists). On an analyser without extension support those nine narrow nothing — the
annotations' honest floor.

### Type tests

```php
->typeTests('tests/Types')
```

Every call to one of PHPStan's assertion functions — `assertType()`, `assertNativeType()`,
`assertSuperType()`, `assertVariableCertainty()` — in a `*.types.php` file under that directory is a
test in the run, and so is every line ending `// crucible-type-error <identifier>`, which passes
only when PHPStan reports that error there —
[`examples/07-type-tests`](examples/07-type-tests/ids.types.php):

```php
assertType('list<int>', ids());

$sum = ids()[0] + 'x'; // crucible-type-error binaryOp.invalid
```

PHPStan analyses the files once, through your phpstan.neon. An error on no assertion's line, or a
file with no assertion at all, is the file's own errored entry: a type test that tests nothing is
not a pass. The suite is named `types`, so `--exclude-testsuite types` keeps a quick edit loop
quick.

### Observed types

```bash
crucible --observe-types
```

The suite runs with every class of the configured source watched: each call that returns records
the types its parameters received and it returned, and checks them against the function's
phpdoc. A docblock that says `@return Book` on a method a test saw return `null` fails the run,
with the value:

```
Check "phpdoc contradicted by a test" failed: expected 0, got 1.
src/Shelf.php:19 App\Shelf::find() return: @return Book, $: expected App\Book, got null (1 of 2 calls)
```

A call that throws is left out: a test passing a value the contract forbids, to see the exception,
is testing the edge of the contract, not the contract. A tag the method does not restate is read
from what it overrides or implements, and its names where that tag is written. A slot whose type
names a template or a type alias, `self`, `static` or `$this`, or uses syntax Crucible's type reader
does not read, is not checked. Every slot's types go to `.crucible.cache/observed-types.json`, where
a type a phpdoc does not state yet can be read off — spec/cache-formats.md describes it.

The files keep their own paths while they are watched, so `__FILE__` and reflection see nothing
different. A class is watched when it autoloads; a file required by its path is not, and neither are
tests running in another process, `--parallel` or process isolation.

---

## 14. Migrating from PHPUnit

1. `composer require --dev cruciblephp/crucible`
2. `./vendor/bin/crucible migrate-config` — converts `phpunit.xml` and reports anything it could
   not translate
3. `./vendor/bin/crucible` — the suite should be green
4. `composer remove phpunit/phpunit`

Step 2 writes `->phpunitCompatibility()` into the new `crucible.php`: the migrated tests extend
`PHPUnit\Framework\TestCase`, and Crucible answers PHPUnit's names only when the configuration
declares them (D-200). While `phpunit/phpunit` is installed that is migration mode; after step 4
Crucible's classes answer every name, so `PHPUnit\Framework\TestCase` keeps resolving with no
PHPUnit in the tree.

The declaration is for code you cannot edit, such as a framework's base class. Your own files
move to Crucible's names: `./vendor/bin/crucible doctor` lists each of your files that still
names a declared PHPUnit or Mockery class, `./vendor/bin/crucible migrate-names` shows the
rewrite of each, `--auto-fix` writes them after a full backup, and `--revert` restores them.

One cleanup to do **before** step 4, which the first real migrations hit: a shim your project
declared under a `PHPUnit\Framework\*` name. Before Crucible provided the logical constraints
itself, Symfony's BrowserKit and DomCrawler assertion traits needed a project-local
`PHPUnit\Framework\Constraint\LogicalAnd` to keep working — and that hand-written class now
collides with the alias that answers the same name. A declaration and an alias of one class
name cannot coexist: if your shim loads after the aliases (a `require` in the bootstrap, an
`autoload.files` entry), PHP dies with a raw `Cannot redeclare class` fatal at bootstrap load,
which no error handler can intercept; if it was already loaded when Crucible configures, the
compatibility layer fails fast instead, naming the class. Either order says the same thing:
the shim is obsolete now, so delete it — the same for any other class declared under a name
the aliases cover (`LogicalOr`, `LogicalNot`, the doubles, ...).

Two orderings a Symfony migration depends on. Configuration's `->ini()`, `->constant()` and
`->env()` apply before the bootstrap, so `Dotenv::bootEnv()` sees the configured `APP_ENV` (see
§2). And pre-run output goes to the terminal stream, so the banner and the configuration notes no
longer set `headers_sent()`; a test that boots a kernel with a native session no longer fails on
them.

If step 3 isn't green, run `./vendor/bin/crucible compat-check` before digging in by hand.
While the incumbent is still installed (it's the oracle being compared against), it runs your
real suite through both engines and reports every test that passes on the incumbent but fails on
Crucible, with Crucible's own failure message beside it. If Crucible couldn't build the suite at
all, the first thing it prints is the error that stopped it.

The oracle is `vendor/bin/pest` on a Pest project and `vendor/bin/phpunit` otherwise, because
PHPUnit's binary refuses to run a Pest suite at all. Classic PHPUnit classes in a Pest project are
read from the same run's PHPUnit event log, which names the class where Pest's JUnit gives only a
description, and placed by the file that declares it.

The exit code says what kind of finding it is:

- `0` — "No drift". Every test that passed under the incumbent also passes under Crucible. That's a
  stronger signal than the suite merely being green: each of those tests asserts something both
  engines agree on.
- `1` — the engines disagree, which is a finding about your code. On a PHPUnit suite such a test
  usually asserts PHPUnit's own internals (its file layout, its internal method names) rather than
  your code's behaviour: normal friction when changing test runner, not a Crucible bug.
- `2` — the comparison couldn't be made, which is a finding about your setup. That includes any
  test that couldn't be lined up between the two runs: it's named, because a verdict over part of
  a suite isn't a clean one.

`--auto-fix` rewrites the shapes it recognises (it asks first by default), and `--revert` undoes
anything it changed.

A real Laravel 13 application runs green through exactly these steps — factories,
`RefreshDatabase`, Laravel's own constraints, mocks, `--parallel`. Laravel and testbench
require `phpunit/phpunit`, so do **not** remove it; `->phpunitCompatibility()` keeps Laravel's
own `TestCase` running on Crucible. A package using the `orchestra/testbench` meta package
should switch to `testbench-core`, which the doctor reports.

### Upgrading from 1.x

1.x turned the PHPUnit and Mockery aliases on by itself whenever the real package was absent.
2.0 turns them on only when `crucible.php` declares them (D-200). A 1.x suite that relied on the
automatic aliases stops at discovery, before any test runs, with exit 2 and the line to add:

```
Class "PHPUnit\Framework\TestCase" not found, loading tests/Feature/ExampleTest.php (at vendor/laravel/framework/src/Illuminate/Foundation/Testing/TestCase.php:12).
Crucible answers that name only when crucible.php declares ->phpunitCompatibility().
```

1. Add `->phpunitCompatibility()` to `crucible.php` when your tests or your framework's base
   classes name PHPUnit's classes; add `->mockeryCompatibility()` when they use Mockery's names
   without `mockery/mockery` installed. The run then says so: `Aliased: PHPUnit names,
   answered by Crucible (->phpunitCompatibility())`, above the run in the console views and
   at the top of the report once the map closes.
2. Run `./vendor/bin/crucible doctor`: it lists each of your own files that still names a
   declared class.
3. Run `./vendor/bin/crucible migrate-names --auto-fix` to rewrite them to Crucible's classes
   (`--revert` undoes it), and run the suite.

`->phpunitCompatibility()` now takes a plain `true` or `false`: 1.x's `null`, which meant "decide
for me", is gone, and a `crucible.php` that passes it no longer loads.

### Checking the migration

```bash
./vendor/bin/crucible doctor
```

It reports what still needs attention: PHPUnit installed (migration mode; Laravel and
testbench require it, so keep it), the `orchestra/testbench` meta package that requires it
(switch to `testbench-core`), `phpstan-phpunit` still installed (the companion for real PHPUnit
assertions in migration mode; a duplicate only without real PHPUnit), `pest-plugin-phpstan`
still installed, a `phpunit.xml` not yet migrated, the PHPStan extension missing or included
twice, and a `composer.json` that disables package discovery for the bridge. It exits 1 only for
a problem that breaks the drop-in story; migration-mode notes do not fail it.

With `->phpunitCompatibility()` or `->mockeryCompatibility()` declared, it also checks that the
names serve vendor code only (D-200). Each use of a declared name in the project's own files —
the suites, the source scope and `composer.json`'s `autoload-dev` directories — is a problem,
with the class to import instead:

```
  problem tests/Unit/ExampleTest.php:5 names PHPUnit\Framework\TestCase, which ->phpunitCompatibility() answers for vendor code only — import LucianoPereira\Crucible\Framework\TestCase.
```

`crucible migrate-names` lists the same uses as the rewrites that fix them, and writes nothing;
`--auto-fix` writes them, after a full backup of each file, and `--revert` restores them. An
import keeps the short name your code uses, so nothing below it changes:

```
  tests/Unit/ExampleTest.php:8  PHPUnit\Framework\ExpectationFailedException → LucianoPereira\Crucible\Assert\AssertionFailedError as ExpectationFailedException
```

On a Laravel application the package's service provider registers `php artisan test`. The bridge
mirrors the engine's options — including `--last-failed`, `--profile`, repeated
`--testsuite`/`--group`, coverage targets and the display/fail-on switches — and appends tokens
after `--` verbatim, so a new engine flag does not need a release of the bridge.

### Doctrine: replacing DAMA DoctrineTestBundle

`dama/doctrine-test-bundle` wraps every test in a rolled-back transaction through PHPUnit event
subscribers. Crucible's subscribers are reporting plugins — under `--parallel` they live in the
supervisor, one process away from the connection a transaction would run on — so the bundle cannot
be dropped in. The configuration-level equivalent is `->aroundEachTest()`, which runs **in the
process that runs the test**: the parent in a sequential run, each worker in a `--parallel` run,
because every worker re-loads `crucible.php` and builds the same hook.

The closure brackets the whole per-test lifecycle — `setUp()`, the `#[Before]` hooks, the body, the
`#[After]` hooks, `tearDown()` — so the cleanup belongs in a `finally`. That is the one detail a
`#[Before]`/`#[After]` trait could not give you: the after phase is skipped when `setUp()` throws,
and the next test inherits an open transaction.

```php
use LucianoPereira\Crucible\Configuration\Crucible;
use LucianoPereira\Crucible\Test\TestId;

$connection = your_connection_from_the_bootstrap();

return Crucible::configure()
    ->testSuite('unit', 'tests')
    ->aroundEachTest(function (TestId $id, callable $test, ?string $class = null) use ($connection): mixed {
        $connection->beginTransaction();

        try {
            return $test();
        } finally {
            $connection->rollBack();
        }
    });
```

The closure's third parameter is the namespaced class declaring the test, when the declaring
dialect has one — a PHPUnit `TestCase` — and `null` for pest closures and inline checks. It
exists for the exemption a real project needs: a `#[SkipDatabaseRollback]`-style attribute is
one `ReflectionMethod` away, with no reconstruction of the class from the file path:

```php
->aroundEachTest(function (TestId $id, callable $test, ?string $class = null) use ($connection): mixed {
    $skip = $class !== null && (
        (new ReflectionMethod($class, $id->name))->getAttributes(SkipDatabaseRollback::class) !== []
        || (new ReflectionClass($class))->getAttributes(SkipDatabaseRollback::class) !== []
    );

    if ($skip) {
        return $test();
    }

    $connection->beginTransaction();

    try {
        return $test();
    } finally {
        $connection->rollBack();
    }
});
```

A method-level attribute exempts that method; a class-level one exempts the whole class. The
class is a fact the hook is told, never part of the test's identity — `TestId` stays
dialect-neutral, so event streams and partition hashes do not move when a dialect declares
classes or does not.

`$connection` is whatever your bootstrap already builds — the Doctrine `EntityManager`'s wrapped
connection, a DBAL connection, a PDO instance: the transaction API is the same three calls. Call
`$test()` once and return what it returned — that value feeds `#[Depends]` injection. A class-based
extension works the same way when it needs its own dependencies: implement
`LucianoPereira\Crucible\Extension\AroundEachTest` — its `around()` declares the same three
parameters — and register it with `->extension(new ...)` — the interface documents the whole
contract at its declaration. With several wraps the first call is
the outermost; a retried test re-opens its bracket per attempt; and `--no-extensions` silences every
hook for the whole run, workers included.

The bracketed shape above — begin, run, `finally`, and the exemption — is what
`tests/unit/CLI/AroundEachTestCliTest.php` executes end to end, with the two transaction calls
replaced by two log writes: serial, `--parallel 2` (a worker honors the exemption too, because
it re-discovers and is told the same class), a test whose `setUp()` throws, whose bracket still
closes, and a `#[SkipRollback]`-style attribute honored at method level and at class level.

---

## 15. The command itself

### Reading the manual

```bash
crucible manual
```

This document, fullscreen in the terminal: ↑/↓ to scroll, `/` to search, number keys to follow
a link, ⌫ to go back, `q` to quit. It reads Crucible's own copy, installed beside the package,
so it works from any directory. Piped or in CI it prints the same text plainly, once.

`crucible --manual` is accepted too, since `--help` is spelled that way.

### As a PDF

```bash
crucible manual --out=crucible-manual.pdf
```

The same text, typeset monospaced, one page break where the page ends. It is deliberately not
a Markdown-to-PDF conversion: the manual is mostly tables and code samples, and a converter
that has no block for either would drop them without saying so. What you get on paper is what
the pager shows.

### The man page

Read it without installing anything — this form works on both man-db and BSD man, because an
argument containing a `/` is taken as a file:

```bash
man ./vendor/cruciblephp/crucible/crucible.1
```

To install it, ask your own system where man looks rather than trusting a path from a readme —
the directories differ across distributions, and on macOS they differ again between Intel and
Apple Silicon Homebrew:

```bash
manpath | tr ':' '\n'          # the directories man actually searches
```

Then put the page in the `man1` subdirectory of one of them. A per-user location needs no
`sudo` and is on the default path for man-db:

```bash
install -Dm644 vendor/cruciblephp/crucible/crucible.1 ~/.local/share/man/man1/crucible.1
```

On macOS with Homebrew, `$(brew --prefix)/share/man/man1` is the equivalent.

`crucible.1` is deliberately short: starting a run, the common options, the exit codes, and
where the real documentation is. It does not duplicate this manual — it points at
`crucible manual`, which is the whole of it and cannot fall out of date with the binary.

### Shell completion

The `eval` form needs no path and works the same everywhere:

```bash
eval "$(crucible completion bash)"   # in ~/.bashrc
eval "$(crucible completion zsh)"    # in ~/.zshrc, after compinit
crucible completion fish | source    # in ~/.config/fish/config.fish
```

Installing the scripts as files is faster to start a shell, and the locations are per-shell
rather than per-system:

```bash
# bash — $BASH_COMPLETION_USER_DIR, defaulting to $XDG_DATA_HOME/bash-completion
mkdir -p ~/.local/share/bash-completion/completions
crucible completion bash > ~/.local/share/bash-completion/completions/crucible.bash

# zsh — any directory on $fpath; a user-owned one avoids sudo
mkdir -p ~/.zfunc
crucible completion zsh > ~/.zfunc/_crucible
#   then in ~/.zshrc, BEFORE compinit:  fpath=(~/.zfunc $fpath)

# fish
crucible completion fish > ~/.config/fish/completions/crucible.fish
```

The zsh script leads with `#compdef crucible`, so the same output works either way — evaluated
in `~/.zshrc` after `compinit`, or autoloaded from a file on `$fpath`.

The script is generated from the parser itself, not written alongside it, so it cannot offer
an option the binary rejects or hide one it takes. Every alias is included, which means the
PHPUnit spellings complete too.

---

## Credits

1.3.2's Symfony, Doctrine and analyser feedback came from Thomas (lekoala), through the
[issue #2](https://github.com/cruciblephp/crucible/issues/2) report and the pull requests that
addressed several of its items. Thank you.
