<p align="center">
  <img src="assets/crucible.svg" alt="Crucible" width="104" height="104">
</p>

# Crucible PHP

**An independent, XML-free test framework for PHP 8.3+ — drop-in compatible with PHPUnit
suites, engineered like the best runners of other ecosystems.**

## Versioning and the v2 direction

**v1 is in maintenance: bug fixes only.** The `v1` branch (also published as `1.x`) carries the
maintenance releases; `main` carries the v2 work, which ships as pre-releases until 2.0 is
stable. No new features land on the 1.x line.

**v1's drop-in mode was a proof, not a direction.** To show that one engine could run
real suites unchanged (Monolog, phpcpd, a Laravel app), v1 stands in for PHPUnit and
Mockery: it aliases their class names whenever the real package is absent. That proved
the engine. It is also Crucible deciding, from what is installed, to occupy other
projects' namespaces, and that is not how Crucible should work with them.

**v2 is in pre-release, and it breaks that on purpose.** The v2 line ships as pre-releases
on `main`; `v2.0.0-beta.2` is the current one, and `v2.0.0-beta.1` was the first. Crucible
claims a foreign name only when
`crucible.php` declares it, and only for code the project cannot edit, such as a framework
whose base class names PHPUnit's TestCase. Nothing is written to `vendor/`. The project's
own tests import Crucible's names; a suite that needs real PHPUnit or Pest can keep them,
and Crucible runs the real binary and folds its results into the same run, as it already
does for a JavaScript suite. 2.0 is that break and the core's interfaces. Markdown test
documents have begun on 2.x (D-208, D-210, D-211): a `.crucible.md` is a dialect file,
`crucible.md` is its scope, and one document holds several test files. The JavaScript tier
is runner-agnostic (D-212). The documentation-sample runner (a `text` block as the
assertion), the result cache and editor clients remain later decisions.
[WORKING.md](WORKING.md) holds the direction, the measurements and the open questions;
[DESIGN.md](DESIGN.md) holds the binding decisions.

```bash
composer require --dev cruciblephp/crucible
./vendor/bin/crucible --init
./vendor/bin/crucible
```

![Crucible running a suite](assets/run.svg)

And when it finishes — where the time went, in columns, with the verdict last:

![The run report](assets/report.svg)

On a real Pest 5 suite, faster than Pest itself — same 1,926 tests, same machine, alternated
runs; method and raw times in [`benchmarks/manifest.json`](benchmarks/manifest.json):

![Crucible 13.51 s against Pest 5.2.1's 15.25 s on spatie/schema-org's suite](assets/speed.svg)

And 1.1.0 against 1.0.1 on spatie/laravel-data, a Pest suite on Orchestra Testbench, where discovery
and each test class's setup cost 1.0.1 the most:

![Crucible 1.1.0 61.08 s against 1.0.1's 328.52 s on spatie/laravel-data's suite](assets/speed-laravel-data.svg)

Already have a `phpunit.xml`? `./vendor/bin/crucible migrate-config` converts it, and tells you
about anything it could not translate rather than dropping it silently. Then run the whole suite, or
one file or folder as with PHPUnit: `./vendor/bin/crucible tests/Unit/UserTest.php`.

---

## Requirements

**PHP 8.3 or newer, and nothing else.** No runtime dependencies — the extensions below ship
with a stock PHP build.

| | |
|---|---|
| PHP | `>= 8.3` |
| Extensions | `ext-dom`, `ext-mbstring`, `ext-simplexml` |
| Composer dependencies | none |
| Optional | `ext-xdebug` or `ext-pcov` for coverage · Node for the browser tier · PHPStan `>= 2.3` for the built-in extension |

The floor is deliberate: a suite on 8.3 should not have to move the whole project to a newer
PHP to change test runner. PHP 8.6 is exercised as an experimental target in CI; the supported
floor remains 8.3.

---

## Start here

```bash
./vendor/bin/crucible manual
```

The whole manual, in the terminal: ↑/↓ to scroll, `/` to search, number keys to follow a link,
⌫ to go back, `q` to quit. Piped or in CI it prints the same text plainly.

```bash
./vendor/bin/crucible manual --out=manual.pdf   # the same text, as a PDF
eval "$(./vendor/bin/crucible completion bash)" # tab completion: bash, zsh or fish
```

Everything below is a summary. The manual is the real document.

---

## New to Crucible?

Read in this order; every step is runnable.

1. **`MANUAL.md` §1–§3** — install, `crucible --init`, and the three dialects. Do not start
   with `DESIGN.md`; it is 700+ decision records, not a tutorial.
2. **`examples/`** — start with `examples/01-phpunit-dialect`, then `02-pest-dialect`. Every
   sample is executed by the suite, so this is the shortest path from "what is it" to a running
   test.
3. **`MANUAL.md` §8–§14** — selection, watch, coverage, the browser tier, JavaScript suites,
   reporting, and the PHPUnit migration steps.
4. **`php crucible` in this repository** — the self-hosted suite is the best documentation of
   what the engine actually does; run one directory while reading its tests.
5. **`DESIGN.md`** — one decision per entry, with the measurement and the rejected alternative.
   Read the entry for the area you are touching, not the file from top to bottom.
6. **`RESEARCH.md` and `ORACLES.md`** — why the engine looks like this, and which real packages
   the compatibility claims are executed against.

The house rules a newcomer needs before a first change:

- **PHPUnit is the specification, never the source.** No code, templates, doc comments or
  message text are copied from it; read the docs, run the binary, measure the answer.
- **No claim without a result.** A behavior change comes with the test, the oracle run or the
  measurement that proves it; `composer check` is the gate, not a suggestion.
- **One decision per change.** A non-trivial behavior gets a `D-xxx` entry in `DESIGN.md` with
  what was measured and what was rejected. `RELEASE.md` is the shipped record.
- **Oracles are installed, never vendored.** A fresh clone is green with named skips; CI builds
  the oracles and refuses to let a skip hide a missing proof.
- **The floor is PHP 8.3.** PHP 8.6 is an experimental CI target, not a new floor.

---

## Three dialects, one run

```php
// PHPUnit — your existing suite, unchanged.
final class CalculatorTest extends TestCase
{
    public function testAddsTwoNumbers(): void
    {
        $this->assertSame(4, 2 + 2);
    }
}

// Pest — *.pest.php, natively.
it('rounds up', fn() => expect((int) ceil(1.2))->toBe(2));

// Inline — a row on the method itself, from src/Reporting/PrettyName.php.
#[Check(['tests/unit/Runner/SchedulerTest.php'], returns: 'Scheduler')]
public static function ofFile(string $file): string

// Architecture is a test, not a linter.
arch('the domain stays pure')->expect('App\Domain')->toOnlyUse('App\Domain');

// The browser is a first-class tier: the server runs inside the test
// process, so whatever the test faked is what the page sees.
visit('/checkout')->click('Place order')->waitForNetworkIdle()->assertSee('Thank you');
```

Every sample is from [`examples/`](examples) or from Crucible's own source, and both are **run
by the test suite**, so an example that stopped working turns the suite red.

---

## PHPStan, built in

Crucible ships its own PHPStan extension. With
[`phpstan/extension-installer`](https://github.com/phpstan/extension-installer) there is nothing to
wire; without it, `crucible phpstan-init` writes the one include line. It covers what phpstan-phpunit
and pest-plugin-phpstan give a migrated suite — assertions narrow, `expect()` is generic, `$this` is
typed in Pest closures — held line by line against both. And it goes further:

```php
expect($x)->toBeString();          // $x itself is a string now, not only the chain
expect($user)->toMatchShape('array{id: positive-int, tags: list<string>}');
                                   // checked when the test runs, narrowed for PHPStan
```

Dataset rows that the test cannot take are reported before anything runs, `assertType()` calls in
`*.types.php` files are tests in the run, and `Gen::of('<type>')` draws property-test data from a
type string.

It needs PHPStan 2.3 or newer, declared as a Composer conflict. PHPStan's result cache stays
honest: creating, editing or deleting a `Pest.php` re-analyses the files it configures, and
`->in(__DIR__)` resolves as it does at run time. `toBeList()` and `assertIsList()` narrow as PHPStan reads `array_is_list()` with
its own fix for the empty array, on every supported version: a string-keyed array becomes `array{}`.

PHPStan believes a docblock. `crucible --observe-types` checks it: the suite runs with the source
watched, and a phpdoc that refuses what a call passed or returned, `@return Book` on a method a
test saw return `null`, fails the run with the value. What every function received and returned is written to
`observed-types.json`, for the types a docblock does not state yet.

---

## Documentation

| | |
|---|---|
| `crucible manual` | All of it, in the terminal |
| [MANUAL.md](MANUAL.md) | The same document, on the web |
| [HELP.md](HELP.md) | Every command-line option |
| [WORKING.md](WORKING.md) | The v2 direction, measurements and open questions (working notes, not a contract) |
| [examples/](examples) | Executable examples, run by the suite |
| [RELEASE.md](RELEASE.md) | What shipped, traced to its decision record |
| [DESIGN.md](DESIGN.md) | Why each thing is the way it is |
| [RESEARCH.md](RESEARCH.md) | The study behind the design: what other runners and the literature taught |
| [ORACLES.md](ORACLES.md) | The real installs some tests run against, and how to rebuild them |

---

## The idea

**Spec, not source.** Crucible is a clean-room implementation. PHPUnit defines the *behavioral
spec* — assertions, attributes, CLI options, defaults, exit codes — established from public
documentation and black-box observation of the binary, never read as source. No code,
templates, doc comments, or message text are copied from any project.

**Compatibility is executable, not claimed.** 19 fixture suites run against *both* the real
`phpunit` binary and `crucible`, asserting identical outcomes, sequences, counts, issue tallies
and exit codes. Every machine-readable report — Clover, Cobertura, Crap4J, JUnit, TeamCity,
coverage XML — is compared against the incumbent's own writer too, by structure *and* by the
numbers inside it.

**If it can be done better, do it better.** A versioned NDJSON event stream as the single
output substrate, supervisor/worker execution where that stream *is* the IPC, duration-aware
and defects-first scheduling, VMVM-style state isolation, Ekstazi-style impact selection.

[DESIGN.md](DESIGN.md) has the reasoning, decision by decision.

---

## Credits

Crucible 1.5.0 includes work from [Thomas (lekoala)](https://github.com/lekoala), who tested a
Symfony 8.1 / Doctrine / PostgreSQL suite against Crucible, reported what broke in
[issue #2](https://github.com/cruciblephp/crucible/issues/2), the Windows `--parallel` hang in
[issue #27](https://github.com/cruciblephp/crucible/issues/27), the #28 audit, the #29 follow-up and the #31 PHPUnit 14 comparison: the reports
and pull requests behind #22–#25, plus the narrowed-plan, worker-integrity, atomic-write and
watchdog findings. Thank you.

---

**The code is MIT.** The name "Crucible" and the Crucible logo are trademarks of Luciano
Federico Pereira and are **not** covered by that licence — see [LICENSE](LICENSE). Fork the
software freely; do not ship it under this name or mark.

© 2026 Luciano Federico Pereira · [cruciblephp.com](https://www.cruciblephp.com)
