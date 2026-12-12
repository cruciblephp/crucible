# Crucible PHP — Released capability

_As of 2026-12-12 (D-001..D-225, 2.0.0). Every entry traces to a `DESIGN.md` decision
record (D-0xx), written before merge. This file is the record of what **shipped** — which is
now everything that was scoped; `DESIGN.md` holds the reasoning._

Crucible is an **independent test framework for PHP 8.3+**, built from the ground up, whose
observable behavior targets **drop-in compatibility with PHPUnit 13 suites**. PHPUnit is the
*specification* — never the *source*: no code, templates, doc comments, or message text are
copied from it or from any other project. Sole copyright over every line is a project
invariant.

---

## v2.0.0 — 2026-12-12

The stable release of the 2.0 line. It is beta.3 with six fixes, measured against Pest 5.4.0 and
Xdebug; the break of beta.1 and the Markdown documents of beta.2 are unchanged.

- **A negated custom matcher.** D-220: a matcher added with `extend()` runs in its positive form
  under `->not` and passes only when that fails, as Pest's `OppositeExpectation::__call` does. It
  ran un-negated, so `expect('served')->not->toBeServed()` passed while `toBeServed` held.
- **The test's own message.** D-221: the 77 value matchers Pest gives a last `string $message`
  take it at Pest's position, shown on its own line above the failure. `toHaveKey()` and
  `toHaveProperty()` tell an omitted value by `Absent::Value`; `toThrow()` takes Pest's names,
  `$exceptionMessage` then `$message`. `expect($value, $message)` shows its message on a failure
  of a matcher given none, where Pest drops it; MANUAL.md lists the difference.
- **Magic members.** D-222: a member served through `__get` reads as its value; it read as null.
- **Coverage past a file's end.** D-223: Xdebug reports a file's implicit return one line past
  its last, executed whenever the file loads inside a test. The line map drops every line past the
  last one holding anything, so a file required inside its test measures as one loaded before.
- **`--observe-types`.** D-224: brackets are matched by token id, so a string holding a lone
  bracket no longer breaks the rewrite. D-225: a template inherited from an interface is read as
  a template, and a quoted literal is left as written; only phpdocs a call contradicts are
  reported.
- **What 2.0 is not.** The working notes are removed. Their later proposals (reusing passes from
  the result cache, suites orchestrated on the real PHPUnit or Pest binary, markers, stamped
  pages, `crucible redundant`) are not part of 2.0; markers and stamped pages belonged to the
  documentation-sample model that D-208 replaced.
- **The full gate.** Pint, Rector, PHPStan max+strict, the canary, probe 28 and `php crucible`
  are clean: 2187 tests, 2130 passed, 0 failed, 56 skipped (oracles), 1 untested (the pcov driver,
  run in its own CI job).

The same fixes ship to the 1.x line on `v1` and `1.x`. `DESIGN.md` holds D-220..D-225.

## v2.0.0-beta.3 — 2026-12-12

The third pre-release of the 2.0 line. It fixes what was measured against PHPUnit 13.4.7 and Pest
5.1.1, and folds the code clones left in `src/` into one home each. No new features.

- **Pest's contain matchers.** D-215: `toContain` admits a string or an iterable, reads its needle
  in a string through `stringify()`, and picks substring or membership per subject;
  `toContainEqual` declines any non-iterable before any needle. Measured side by side on both
  engines: 88 rows, 54 disagreeing before, 0 after.
- **Reproducible coverage documents.** D-216: under `--reproducible`, Crap4J's `<timestamp>` and the
  coverage XML's `<build time>` take the instant the run's clock gives, as Clover and Cobertura
  already did.
- **PHPUnit's coverage documents, line for line.** D-217: probe 31 compares whole Clover,
  OpenClover and Crap4J documents with PHPUnit 13.4.7, where 252 lines differed. Methods that
  return by reference or are named with a keyword are reported; a method ends on its own closing
  brace; a method is covered when all of it ran; rows come in line order; each OpenClover package
  carries its own totals; numbers print as PHPUnit prints them; Crap4J's `<project/>` is empty.
- **A timed-out gate ends what it started.** D-218: the command's whole process tree gets SIGTERM,
  then SIGKILL after a one-second grace, and the verdict comes at the deadline rather than when
  the command chooses to exit. Windows keeps `proc_terminate()`.
- **A run that cannot proceed exits 2.** D-219: an unknown option, an option missing its value, a
  bad `--order-by`, and a configuration file that is missing or does not load exit 2, as PHPUnit
  does and HELP.md says. A `--bootstrap` that is not there is refused with PHPUnit's words; it was
  skipped without a word. An unknown `--testsuite` stays 1, as PHPUnit's.
- **Tidier tests.** `AtomicFile` answers a `mkdir` failure without a warning. Tests and conformance
  scripts remove their scratch directories through one `TemporaryTree` (tests) and
  `remove_tree()` (conformance), which never follow a link and clear git's read-only bit; a full
  run had left 1,365 `crucible-*` directories behind, and now leaves none.
- **Each thing said once.** phpcpd on `src/` goes from 45 clones to none, and on `conformance/`
  from 10 to none asserted; deliberate parallels are marked with their reason.
- **Documentation.** HELP.md's exit codes and broken tables, the CLI ledger's four PHPUnit 13.4.8
  options, and `Quirk`'s definition of a bug, a quirk, and neither.
- **The full gate.** Pint, Rector, PHPStan max+strict, the canary and `php crucible` are clean: 2168
  tests, 2112 passed, 0 failed, 55 skipped (oracles), 1 untested (the pcov driver, run in its own
  CI job).

The same fixes ship to the 1.x line as v1.5.2. `DESIGN.md` holds D-215..D-219.

## v2.0.0-beta.2 — 2026-12-06

The second pre-release of the 2.0 line. It adds Markdown test documents and the document's
identity across the runner; the 2.0 break from beta.1 is unchanged.

- **Markdown test files.** D-208: a `*.crucible.md` is the crucible dialect written in Markdown;
  its `php` blocks are the file, line N is the Markdown's line, and `__DIR__`/`__FILE__` are the
  `.md`'s. D-210: a `crucible.md` is the directory's scope, refused beside a `Pest.php`. D-211: a
  document may hold several test files — headings and `@file` split them, definitions are shared
  in document order, variables are not, and hooks span the document in one worker; ids and
  snapshots carry the anchor.
- **The document's identity reaches the runner.** D-213: isolation and dependency repair group
  by `(anchor, name)`; a `depends()` on a duplicated name or across test files is refused by
  name; compiled-Markdown symbols force full discovery; a bare manifest name matches only a
  unique name; a JavaScript fence needs a covering suite; a cell that cannot compile is one
  errored test; anchors are `[a-z0-9-]+`.
- **A JavaScript suite, not Vitest's.** D-212: `->javascript()` runs any binary that speaks
  Vitest's command line and JSON report; `->vitest()` is the historical alias.
- **A canary.** D-209: plain PHP checks five known outcomes and the exit code before the
  self-hosted suite; it is a `.crucible.md` document with two test files.
- **Duplication thresholds.** D-214: `minLines`/`minTokens` are `?int = null`, so an unset
  threshold matches `phpcpd`; 70 is the panel's explicit choice.
- **The full gate.** Pint, Rector, PHPStan max+strict, the canary and `php crucible` are clean on
  `main`: 2136 tests, 2081 passed, 0 failed, 54 skipped, 1 untested. The untested is the pcov
  driver on the xdebug matrix; a dedicated PHP 8.3 job runs it with pcov alone. The snapshot
  oracle is installed in CI; without it, the test skips by name.
- **What is not here.** The documentation-sample runner (a `text` block as the assertion), the
  result cache, redundant tests, editors and stamps remain later decisions on 2.x.

The proposal is now `WORKING.md`; `DESIGN.md` holds D-208..D-214; `MANUAL.md` covers Markdown
documents and JavaScript suites.

## v2.0.0-beta.1 — 2026-11-30

The first pre-release of the 2.0 line. It ships the break and the core's interfaces; every
other piece of the proposal is its own decision on 2.x.

- **Foreign names only when declared.** D-200. `->phpunitCompatibility()` and
  `->mockeryCompatibility()` are the only switches that load PHPUnit's and Mockery's names;
  the automatic "on when the package is absent" default is gone. An undeclared missed name
  is a configuration error naming the line to add, `migrate-config` writes it, and the run
  names what it declared (`Aliased: …`). The project's own files import Crucible's names;
  `crucible doctor` reports what still names a foreign one, and `crucible migrate-names`
  rewrites it (`--auto-fix`, `--revert`).
- **One rule for every alias map.** D-202. A name already loaded refuses the whole map, so
  nothing is half-aliased. Beside an installed Mockery the declaration is refused rather
  than skipped, and the doctor says so first.
- **Pest beside Crucible.** D-203. The `crucible` script marks Pest's family as loaded in
  Composer's guard before the autoloader, so `vendor/bin/crucible` runs a real Pest project
  with its Laravel plugin, serial and `--parallel 2`, with no `-d auto_prepend_file`.
- **Checks before the tests.** D-204. Command gates and checks run after `run:start`; the
  existing stop options decide whether a failure ends the run there. A check that reads what
  this run's tests produce declares it (`ReadsTestOutput`) and runs after them.
- **The cache prepared for analysis.** D-205, D-206. A cache another Crucible version wrote
  is flushed; every run writes `.crucible.cache/declared-names.json`, and PHPStan's
  bootstrap aliases only what it declares. With no file, D-049's loadability rule stands.
- **A location on every test.** D-201. `--list-tests-json` lists each test's id and
  `file:line`; `crucible path/to/FooTest.php:42` runs it. `--list-tests` and
  `--list-tests-xml` are unchanged.
- **The Pest vocabulary declares itself.** D-207. A `.pest.php` (or `*.crucible.php`) file
  says which vocabulary it is written in; there is no `->pestFunctions()`, and the Pest
  plugin names load with the vocabulary.
- **The fixes that belong to both lines.** v1.5.1: `arch()->expect([...])` and
  `->ignoring([...])` take a list, `visit()` honors `CRUCIBLE_PLAYWRIGHT_ROOT`, the Passed
  tree cannot fold away, `crucible doctor` knows its own checkout, the supervisor's
  diagnostics have a stream, the Laravel fixture clears the parallel variables, the CLI
  snapshots normalize the banner's version. phpstan-crucible v1.0.1: a trait's method is
  judged by its own file's coverage.
- **The Windows gate.** The Pest hold-back compares family paths with forward slashes, so a
  Windows `realpath()` cannot skip the family; the CLI listing reads its raw output without
  a POSIX-only redirect; and the map and undeclared-name assertions follow `PHP_EOL`.

The full oracle gate on this tree is the handoff's: macOS, PHP 8.5.12, every oracle
installed — 2098 tests, 2089 passed, 0 failed, 0 errors; 6 skips, 3 untested, 3 warnings;
`composer conformance`, `analyse:oracles`, `lint`, `refactor:check` and `analyse` clean; a
3,583-test Laravel app and a real Pest 5.3.7 project pass. This checkout's own gate on
Linux / PHP 8.5.13: 2100 tests, 2047 passed, 0 failed, 0 errors, 52 skipped (no oracle
installs), 1 untested, 3 warnings; Pint, Rector and PHPStan max+strict clean.

## v1.5.0 — 2026-11-26

The accepted items from Thomas (lekoala)'s #31 comparison, and the boundary that keeps the
engine framework-agnostic.

- **Partial coverage runs union the impact map.** D-198. A `--filter`ed, `--changed` or
  `--coverage-filter`ed run used to replace the whole map with its subset, erasing the observed
  edges of every test it did not execute. It now unions per test file, drops only a test file
  whose file no longer exists, and merges the hashes it read. The cache shape is unchanged (v2).
- **An environment file is declared, not inferred.** D-199. `->environmentFile('path')` is a
  repeatable declaration in `crucible.php`; a change to the file widens impact selection and is
  named by watch. Crucible does not read, parse or create it. The engine has no
  `.env.testing`/`.env.test` hardcode and no framework detection; the project declares its file.
  `->env()` remains the value/guard, including `force: true` for destructive tests.
- **The #31 disposition.** D-197. #1 accepted and fixed; #7 rejected as a default; #2 open; the
  rest rejected for the near future.

## v1.4.6 — 2026-11-25

The clear violations from Thomas (lekoala)'s #29 follow-up, separated from the items that are
documented limitations or shape questions.

- **Watchdog inactivity.** D-190 and the manual say a unit that *stops reporting* is killed; the
  timer started once at dispatch. Every event frame now renews the deadline, so two healthy
  2.5 s tests under a 4 s watchdog survive even though the unit takes 5 s in total.
- **Cold mutation stdout.** The supervisor drains every worker's stdout; the cold mutant
  executor did not, so a mutant printing more than a pipe buffer blocked until the timeout and
  was reported as timed out. It now drains on every poll.
- **Foreign starts.** An unexpected `test:start` is counted against the unit like a finish,
  logged to stderr, marks the run incomplete and never reaches the one true stream.
- **Git refs.** `ChangedFiles::fromGit()` refuses a reference beginning with `-`; the value is
  placed where git reads revisions, so it must not be parsed as an option.
- **The last spec-listed cache artifact.** `observed-types.json` now goes through
  `AtomicFile`, completing `spec/cache-formats.md`.
- **Vitest workspace topology.** `pnpm-workspace.yaml`, `nx.json`, `turbo.json` and `.npmrc`
  now run the suites they configure in full, the same as a lockfile. D-192.
- **Absolute-path semantics.** Four host-dependent checks use
  `WorkingDirectory::isAbsolute()`; display code uses the new
  `isAbsoluteAnyPlatform()` for paths produced on another platform. D-193.
- **Gitlink changes widen.** A changed directory (a submodule gitlink) runs the PHP suite, keeps
  the type tier and runs every Vitest suite in full instead of selecting nothing. D-194.

The review deliberately left these as documented or design questions: a worker's post-`run:finish`
exit code (D-022), non-module shared files outside a Vitest root (D-080), the dependency index's
fresh-only save (D-179), the forgeable event marker (no security boundary), the deprecations
baseline and the worker dependency handoff (both outside `spec/cache-formats.md`), and the
`doctor` migration-mode shape. D-191–D-196.

- **Laravel migration is proven, not assumed.** A real Laravel app with PHPUnit beside it runs
  its own `Illuminate\Foundation\Testing\TestCase` and a `testbench-core` TestCase through
  Crucible: HTTP, container/facade, `RefreshDatabase`, 7/7 against the real PHPUnit baseline.
  `doctor` no longer tells Laravel/testbench projects to remove PHPUnit, and treats
  `phpstan-phpunit` as the migration-mode companion. `LaravelMigrationTest` runs the same probe
  through both binaries, and the browser CI job path-installs Crucible into the Livewire oracle
  and runs it with `--fail-on-skipped`. D-196.

Full gate: 2046 tests, 0 failed, 0 errors, 0 risky; all 19 conformance fixtures conform;
phpunit/mockery compatibility analysis clean.

---

## v1.4.5 — 2026-11-25

A test-only follow-up to v1.4.4. The atomic-file mode-preservation assertion assumed POSIX mode
bits; Windows reports synthesised permissions, so the new test failed the Windows gate. It now
carries the same POSIX-only requirement as the other mode-bit tests. No runtime change.

Full gate: 2034 tests, 0 failed, 0 errors, 0 risky on Linux; all 19 conformance fixtures conform.

---

## v1.4.4 — 2026-11-25

An eleven-finding audit from Thomas (lekoala) as #28: places where a green or complete-looking
run could be narrower than its plan, or where a rewrite could lose the previous copy. The shared
rule is that a verdict may only describe work actually done.

- **Narrowed plans are not complete.** `--last-failed` was missing from the CLI half of D-071's
  `fullSuite`, so a run that selected only the previous failures emitted `complete: true` and
  the snapshot/property pruners deleted entries for tests it did not run.
- **Real PHPUnit class outcomes.** `setUpBeforeClass()` on a real PHPUnit-descended class throws
  `PHPUnit\Framework\SkippedTest`/`IncompleteTest`; the before-all catch now recognizes both.
  Verified against the real `phpunit` oracle, not an imitation of its exception classes.
- **Cross-package Vitest selection.** An in-root module is now offered to the sibling suites'
  `related` set; Vitest's graph decides whether any test there reaches it. D-080's old
  in-root narrowing is superseded.
- **Type suites survive dependency changes.** `composer.json`/`composer.lock` and `.stub` files
  are type-analysis inputs, so a dependency bump no longer drops the type tier.
- **Configuration and bootstrap helpers are environment.** Project files gained by the active
  configuration or bootstrap are added to the impact environment set.
- **Coverage workers cannot silently lose data.** A worker with no driver logs the reason and
  runs nothing; a missing artifact is a failed run, not a smaller merge.
- **Spawn failure and stop-on parity.** A null worker clears `accounted`, and the resolved
  stop-on policy rides the worker manifest while the supervisor halts dispatch.
- **Atomic state writes.** A shared `AtomicFile` writes beside and renames over the result
  cache, property database, snapshots, inline-snapshot source, coverage maps, dependency index,
  manifest and mutation journal.
- **Hung units get a verdict.** `->watchdog($seconds)` (default 600, `0` disables) terminates a
  silent worker unit and reports its unfinished tests errored.
- **Documentation and fixtures.** The impact rule (deletions/manifests/environment widen;
  undeclared non-PHP changes select nothing and exit 0; watch widens) is stated as implemented,
  the JS and stop-on sections describe the new behavior, and the listing fixture no longer
  writes a tracked cache. D-190.

Proven against the real oracles: all 19 conformance fixtures conform and the phpunit/mockery compatibility tier of
`composer analyse:oracles` is clean (the Laravel/Livewire, phpcpd and Pest tiers skip by name
without their oracles). Full gate: 2034 tests, 1984 passed, 0 failed, 0 errors, 0 risky, 49 skipped
(optional oracles), 1 untested.

---

## v1.4.3 — 2026-11-24

A Windows-only `--parallel` regression, reported by Thomas (lekoala) as #27 and bisected to
`d3f16d0`.

- **Windows worker transport.** v1.4.2 sent events on stderr behind the marker but left stderr a
  `proc_open()` pipe. On Windows such a pipe cannot be read without blocking, and `stream_select()`
  waits on sockets only, so a worker blocked on a full stderr pipe while the supervisor blocked on
  a silent stdout: `--parallel` hung after the banner once a worker wrote about 6 KB of events.
  The worker's stderr is now a per-worker file on Windows — the same stream, frames and user text
  in write order, read through a second handle by offset and polled every millisecond — while
  POSIX keeps its pipe. stdout goes to the null device; a crashed worker keeps its log and the
  path rides in the error. D-189. Rejected: a separate event file (D-124 ordering), a socket
  descriptor (a temporary listener on every interface, firewall/EDR noise), and blocking pipe
  reads (the deadlock).
- **Gate.** Windows CI now runs `php crucible --parallel 2`; it previously ran the suite
  sequentially and never read a worker's output, which is why the matrix stayed green while
  `--parallel` hung.
- **Tests.** `WorkerStderrChannelTest` and a file-channel `WorkerProcessTest` case exercise the
  reader on every platform.

Full gate: 2019 tests, 0 failed, 0 errors, 0 risky; CI green on PHP 8.3–8.5, Linux and Windows;
8.6 experimental green.

---

## v1.4.2 — 2026-11-23

Four fixes from the 1.4.1 report set, plus the diff gate that keeps the next review
honest. Thanks to Thomas (lekoala) for the reports and patches behind #22–#25.

- **Worker events.** A raw `fwrite(STDOUT, 'x')` without a newline could glue itself to the
  NDJSON frame carrying a failure; the supervisor skipped the line and reported a lost
  result. Events now travel on the worker's stderr behind `WorkerProcess::EVENT_MARKER`,
  stdout is drained, and user stderr keeps its write-order attribution for D-124. The
  terminal status is cached so a signal survives the second `proc_get_status()` call. D-189.
- **Impact selection paths.** The loaded configuration and configured bootstrap are
  canonicalized at the selection boundary, the way the change set already is: a relative
  `--configuration` now widens the run, and a broken bootstrap symlink widens with its name
  instead of disappearing from the comparison. D-036.
- **Type suite.** A deletion now counts by name: PHP source, PHPStan's configuration
  (`phpstan.neon`, `phpstan.neon.dist`, `phpstan.dist.neon`, and included `.neon` files), or a
  name that cannot settle what it was. An edit to `phpstan.neon.dist` keeps the suite too. D-130.
- **Fingerprint.** The suite walk is memoized per directory for the length of one call, so a
  3,000-row fixture walks and globs once per directory instead of once per case: 350 ms → 2.4 ms,
  with a byte-identical key. D-188.
- **Gate.** A CI diff-hygiene job rejects leftover conflict markers and whitespace errors in a
  pull request's own diff.

Full gate: 2016 tests, 0 failed, 0 errors, 0 risky; CI green on PHP 8.3–8.6, Linux and Windows.

---

## v1.4.1 — 2026-11-21

A test-only portability fix for the 1.4.0 gate. No runtime behavior changed.

- **PHP 8.3/8.4 gate.** The new handler-stack tests read `get_error_handler()`, which exists
  only from PHP 8.5, and one nowdoc fixture contained the word `PHP`. The collector already
  read the stack with a portable probe; the tests now use the same probe and the fixture
  comment no longer contains the delimiter. The full gate on 8.3 and 8.4 is green: 1992 tests,
  0 failed, 0 risky. D-187.

---

## v1.4.0 — 2026-11-21

The release after the PHP 8.6 / PHPUnit 13.4.8 / Pest 5.3.7 / Vitest 5.1.1 cycle. The floor
stays PHP 8.3; 8.6 is an experimental CI target.

- **PHP 8.6 experimental target.** The self-hosted suite, PHPStan, Rector and the
  generated-code tier pass on 8.6.0. Two 8.6 deprecations fixed: `ReflectionMethod::invoke()`
  with an object for a static method (`CurrentTest::call`) and the one-argument
  `ReflectionMethod` constructor (`Observer::describe`, now `createFromMethodName()`). Ubuntu-only,
  non-blocking, no xdebug (no stable 8.6 build), Pint kept with its upstream `spl_object_hash()`
  warning. D-181.
- **Class-level skips are skips.** `markTestSkipped()` and `markTestIncomplete()` are public
  static like PHPUnit's, and a `setUpBeforeClass()` that calls either marks every test in the
  class skipped instead of erroring it. `--fail-on-skipped` exits non-zero. Verified on PHPUnit
  13.4.8. D-182.
- **A Vitest file-level failure is a failure.** A crashed file or a throwing `beforeAll()` is one
  `test file` failure, and a non-zero Vitest exit with an all-green report is a failed suite
  event. Verified on Vitest 5.1.1: 1 passed, 2 failed, 1 skipped, exit 1. D-183.
- **Visible names.** Control characters and ANSI escapes in test and data-set names print as
  `\u{XXXX}` in the human-facing views, matching PHPUnit 13.4.8. D-184.
- **Selection reaches the JS suite.** `--shard M/N` forwards to Vitest, and `--last-failed`
  narrows the PHP result-cache selection and forwards Vitest's own flag. D-185.
- **The Laravel edge has a doctor.** `crucible doctor` checks PHPUnit in migration mode, the
  Testbench meta package, duplicate `phpstan-phpunit`/`pest-plugin-phpstan`, a leftover
  `phpunit.xml`, double-included PHPStan wiring, and a `composer.json` that disables package
  discovery. `phpstan-init` names a duplicate extension too. D-186.
- **`php artisan test` is the engine's surface.** The bridge mirrors the engine's options —
  `--last-failed`, `--profile`, repeated `--testsuite`/`--group`, coverage targets/floors,
  display/fail-on switches — forwards every declared option by name, and accepts tokens after
  `--` verbatim. D-186.
- **Laravel error-handler hygiene.** A full handler-stack flush restores the saved handlers
  without a risky verdict; a popped capture that leaves a frame is still risky. Verified on the
  real Laravel Feature suite. D-176 (amended).
- **Comparative.** PHPUnit 13.4.8 conformance: all 19 fixture suites conform. Pest 5.3.7 still
  has the `toThrow()` interface-as-message bug, so `Quirk::ThrowInterfaceAsMessage` stays.

Gate: `composer check` on PHP 8.5 — **1992 tests, 1950 passed, 0 failed/errors/risky**, 41
skipped, 1 untested; on PHP 8.6.0 — **1949 passed, 40 skipped, 3 untested**.
`analyse:generated`, Pint, Rector and PHPStan clean. The Laravel bridge lane ran against a real
`livewire-oracle`: `CrucibleServiceProvider` 3/3 and `BrowserKernelHandler` 5/5.

---

## The proof

- **Self-hosted since Phase 4**: Crucible's own suite (1992 tests across four dialects,
  **1950 passed, 41 skipped** on the PHP 8.5 gate; **1949 passed, 40 skipped** on 8.6 — the
  skips are oracle- and coverage-dependent, named by the suite, never silent) runs on
  Crucible; `phpunit/phpunit` was removed from dev dependencies — zero
  PHPUnit code in the tree or in vendor.
- **Executable conformance**: 19 fixture suites run against the real oracles — the `phpunit`
  binary, and for the mocking lane the real `mockery/mockery` with its own PHPUnit — and
  against `crucible`, asserting identical outcomes, sequences, counts, issue tallies, and exit
  codes. All conform. The harness has caught real bugs on six separate occasions, and was
  itself found wrong once (D-099): keying tests by method name alone collapsed same-named
  methods from different classes into a single comparison, so a divergence in one of them
  could not be seen. Keyed by file now, which made every fixture's comparison stricter.
- **Every machine-readable output compared against the incumbent's own writer** — Clover,
  OpenClover, Cobertura, Crap4J, JUnit, TeamCity and `--coverage-xml`, by shape *and* by
  value, plus `--coverage-php` held to the properties that apply to it (D-100/D-101/D-102).
  This found four of five formats wrong, including a Clover document declaring `loc="0"` for
  every file, and a coverage ratio reading 63.6% where the incumbent reads 42.9% on the same
  code. Nothing else could have caught either: the suite was green throughout.
- **The complete PHPUnit 13 assertion surface**: all 176 `assert*` methods, the last 45 built
  and proved against the oracle case by case rather than audited away (D-099).
- **Four independent real-world benchmarks** — not a fixture built for this project, an
  unrelated project's own test suite. Each found and closed real engine gaps rather than
  confirming a suite already known to pass (D-092/D-093/D-094/D-095/D-096/D-097, and D-112
  for the fourth). Measured at pinned refs, each beside the real tool on the same checkout.
  Three need no source change; Monolog needs `compat-check --auto-fix` for five tests that
  assert PHPUnit's own internals, which is recorded in the manifest and reversible:
  `spatie/schema-org` at `a02be78…` on Pest 5.1.1 — 1926 tests, 1926 passed, 0 failed,
  against the incumbent's own 1926 and 31,059 assertions at the same commit. The project pins
  `pestphp/pest ^5.0.4` itself, so nothing was overridden. It is the case that found the
  discovery-level false green of D-112;
  `spatie/laravel-data` at 4.23.0 — 1338 tests, 1324 passed, 0 failed, 0 errors, 11 skipped,
  3 incomplete, where real Pest v4.7.8 collects the same 1338 and passes the same 1324 (its
  remaining three split as 2 incomplete + 1 todo, which moves no test between outcomes);
  Monolog at 3.10.0 — 1155 tests,
  1115 passed, 0 failed, 22 skipped, against real PHPUnit 11.5.56's own 1155 tests, 2132
  assertions and the same 22 skips at that ref, after `compat-check --auto-fix` rewrites the
  five tests asserting PHPUnit's own internals.
  `phpcpd-next/phpcpd` at v2.0, its latest release — 710 tests, 710 passed, 0 failed in 61.1s
  on Crucible 1.0.1, against the incumbent PHPUnit 11.5.55's own `OK (710 tests, 55330
  assertions)` in 57.9s. It was pinned at v1.4 (271 tests on Crucible 0.9.0) until 1.0.1. The
  `tests/_guard.php` runner-name allowlist that blocked every tag from v1.0 to v1.3 was
  replaced in v1.4 by a `SCRIPT_FILENAME` comparison, which is what makes these refs runnable;
  it needs `->phpunitCompatibility()` in `crucible.php`, because phpcpd-next's own
  `require-dev` installs `phpunit/phpunit` and D-019 otherwise stands the aliases down.
  `benchmarks/manifest.json` carries each case's ref, exact steps
  and status (`measured` / `reconstructed` / `blocked`), so a claim's standing is stated rather
  than implied.
- **The drop-in story, live**: a real Laravel 13 application runs green, unmodified —
  migrate-config'd `phpunit.xml`, factories + RefreshDatabase, Laravel's own constraints,
  JSON assertions, mocks, HTTP kernel boot — sequential and `--parallel`, with
  `composer remove phpunit/phpunit` as the only change. The browser tier runs there too:
  kernel-backed relative `visit()` URLs with the test's own state reaching the served pages
  (D-065), beside the app's real `mockery/mockery` (the aliases stand down, D-019).
- Quality gate on every phase: PHPStan max + strict rules, PER-CS 2.0 (Pint), Rector clean,
  suite green (`composer check`), conformance suite (`composer conformance`).

## Core engine (phases 0–9)

| Phase | Shipped | Records |
|---|---|---|
| 0 Scaffold | Identity, toolchain, typed `crucible.php` configuration (no XML), CLI skeleton | D-001..007 |
| 1 Kernel | Immutable event objects, single-writer dispatch, **NDJSON event stream** as the one output substrate (envelope `{ver,event,ts,seq}`, 8 events, byte-exact golden schema test) | D-009..011 |
| 2 Assertions | Constraint core + canonical Exporter + LCS Differ + the equality spec (numeric juggling rules, recursive delta, canonicalize, DateTime instants, cycle guard); ~140 of ~176 spec methods incl. file-content, JSON comparisons, EXPECTF format strings, float specials. The long tail (XML family, whitespace variants, `assertArrays*`, factory statics) is audited-and-declined: zero occurrences across a real production Laravel 13 suite, the whole framework source, 61 vendor packages, and the conformance corpus (D-070) | D-012/D-070 |
| 3 Metadata | 49-attribute vocabulary as readonly value objects — attributes ARE the metadata, no parallel hierarchy; marker-filtered reflection parser; programmatic construction for dialect frontends | D-013 |
| 4 Test model | Dialect-neutral `TestDefinition`/`TestGroup`; phpunit frontend (token-scan class locator, discovery-time dataset expansion); TestCase lifecycle; `#[Depends]` topological order + result injection; hook attributes by priority; **self-hosting flip** | D-015/D-016 |
| 5 Doubles | Reflection-generated doubles (typed codegen, process-global cache, constructor bypass); createMock/Stub/configured; `expects()` + full `willReturn*` family; auto-returns with recursive stubs; call-time overflow failure + end-of-test verification; `T&Mocked` typing. Full builder parity (D-046): `getMockBuilder()` with every PHPUnit 13 knob, `onlyMethods()` partial doubles (unlisted methods run real code), `createPartialMock`, intersection-of-interfaces doubles, the expectation-less-mock advisory notice + `#[AllowMockObjectsWithoutExpectations]`, MockObject/MockBuilder compat aliases — pinned by conformance fixture 17. Found and fixed: the pest dialect never verified mock expectations | D-017/D-046 |
| 6 Runner | VMVM-style state isolation (snapshot/restore globals/statics/env/ini, strict-pollution-risky); deterministic scheduling — JSON result cache, `--order-by` with dependency-deferral repair, seeded replayable random, history-aware **defects-first**; supervisor/worker pool where **the NDJSON stream is the IPC**, `--parallel N` with LPT scheduling, all three separate-process attributes, crash-accountable workers | D-020..022 |
| 7 CLI & config | Typed closed CLI (unknown options are errors), CLI-overrides-config as null-coalesce, `--filter` spec semantics, group/suite selection, stop-on switches — selection survives the worker boundary; `crucible migrate-config`, the one sanctioned phpunit.xml read, never silently lossy | D-023/D-024 |
| 8 Reporting | TestDox (parallel-safe buffered sections), TeamCity live protocol, JUnit XML, Markdown report — all pure event-stream listeners. **Issues are not outcomes**: per-test deprecation/notice/warning capture with self/direct/indirect attribution, typed `->deprecationThresholds()` budgets, merging JSON baseline, `--colors`. Plus (D-068) the postponed **PDF 1.4 report** (`--log-pdf`): a hand-written, dependency-free writer — base-14 fonts, uncompressed streams, WinAnsi with honest degradation, byte-deterministic output (run date from the event stream, not the wall clock), inverted table headers, `->reportTitle()` archival titling, version-branded — same buffered listener shape, zero engine changes. Plus (D-075) **untested classification**: a skip that could not run — an unmet `#[Requires*]` or an unmet `#[Depends]`, the only two non-body skip origins — carries a `blocked` flag (gated to a genuine skip, so an `->expectsSkip()` that reconciles to a pass sheds it) and reports as *untested*, not a defect. No new outcome — a subset flag over `Skipped`, mirroring `quarantined`, round-tripped through the parallel stream; `RunSummary` gains an `untested` subset-count (absent from `total()`, never double-counted). Every human reporter splits the two skip figures and lifts the blocked skips out of Problems into a quiet **Untested** block grouped by reason — the missing capability stated once, the tests it stopped beneath it — placed after Problems so real defects still lead. The presence-check messages read as the consequence (`PHP extension xdebug is missing`) while the `#[Requires*]` attribute keeps `required`; the machine formats (JUnit `<skipped>`, TeamCity `testIgnored`) are left correct as they stand | D-025/D-026/D-068/D-075 |
| 9 Conformance | The 16-fixture harness + opt-in PHPUnit-namespace compat aliases (auto drop-in when phpunit absent, D-019 coexistence policy); the real-Laravel milestone and the long tail it surfaced | D-018/D-019/D-027 |

## Growth tier (G1–G5)

| Step | Shipped | Records |
|---|---|---|
| G1 Laravel | Byte-compatible `TEST_TOKEN`/`UNIQUE_TEST_TOKEN` (slot-stable, exported before bootstrap, verified against the real `ParallelTesting` facade); CI sharding `--shard M/N` on the stable TestId hash; the bridge package — `php artisan test` backed by Crucible with the full `ParallelTesting` lifecycle contract, proven by composer-installing crucible into the real app | D-028/D-029 |
| G2 Pest dialect | `*.pest.php` runs natively, mixed with other dialects, zero engine changes: test/it/describe, hooks, uses(), full `expect()` matcher surface + modifiers + higher-order expectations, todo/wip/done, skip variants, `fails()`, Cartesian `->with()`, `->repeat(n)`, suite-level Pest.php scopes, trait composition, shared per-folder datasets. Refuses when the real Pest is installed. Todo is **engine-visible metadata** (D-045): `--todos` lists open work in every dialect (`--assignee`/`--issue` narrow it, empty listing exits 0), and the phpunit dialect takes `#[Todo]` as a plain attribute | D-030..033/D-045 |
| G2b Crucible dialect | `*.crucible.php` v1 = the pest vocabulary minus the ceremony: `check(fn() => add(1, 2))->toBe(3)` (auto-named from a trailing comment or its own source line) and `table(add(...), [[1, 2, 3]])` I/O rows; `property()` added at G5 (v2) | D-034 |
| G2c Inline dialect | Tests inside application source: `#[Check]` constant-expression I/O tables on methods and functions (returns/throws/bare smoke; non-public targets via reflection closures) + `@crucible` docblock doctests compiled into the file's namespace (typos are load errors). Marker pre-filter over `source` dirs; markers are the opt-in. Crucible's own `src/` dogfoods it | D-035 |
| G3 Inner loop | Impact selection: `--changed[=ref]` / `--related <files>` over a lazily-built static dependency graph (token scan → Composer-autoloader resolution, vendor excluded, Pest.php/Datasets edges); safety-first widening with reasons named; zero affected = exit 0. `--watch`: fresh child process per run, polling + debounce, **sticky failed-only across edits** with one green-confirmation full run, failed-first ordering, interactive keys. The two deferred leftovers — a `--standalone` warm process and an mtime scan cache — were profiled and declined on the numbers (≤ 70ms and 28ms recoverable against a 400ms watcher latency floor) | D-036/D-037/D-044 |
| G2 extended | `pest()->printer()->compact()` (suite-declared printer preference; the CLI flag still wins) and the arch presets: ten class-shape matchers on expect() — `toBeFinal/Abstract/Readonly/Interface/Enum/Trait`, `toExtend`, `toImplement`, `toUseTrait`, `toHaveMethod` — reflection at match time, negation free through `->not`. The full `arch()` namespace-sweeping subsystem is declined (static-analysis territory) | D-066 |
| G4 Flakiness | Retry-with-classification: `--retries`/`->retries()`/`#[Retry(N)]`, **pass-on-retry = FLAKY** (attempt count on the event, `--fail-on-flaky` policy, workers via manifest). Quarantine: `#[Quarantined]`/`->quarantine(ids)` — failures run and report but never fail the build; passing quarantined tests named as release candidates. `crucible flakes --rounds N`: deterministic iDFlakies hunt — seeded random rounds, exact-seed replay + isolation classify order-dependent (with printed repro recipe) vs non-deterministic vs broken. Plus (D-043): retry **backoff** — fixed/exponential delay with cap and jitter, configured or per-`#[Retry]`, CLI count override keeps the shape — and Surefire **`<flakyFailure>`/`<rerunFailure>`** JUnit markup carrying each attempt's real failure | D-038/D-043 |
| G5 Property-based testing | Engine-owned `Property::forAll(Gen…)->check(fn)`: choice-stream generation, **integrated shrinking** (edit the recorded sequence, replay — survives map/suchThat for free), shortlex-minimal counterexamples with `->seed(S)` replay recipes; `Gen::int` shrinks toward zero, lists/strings use biased continuation choices; `property()` sugar in the pest/crucible dialects, callable from every dialect including doctests. Plus (D-040): the redistribute-and-delete shrink pass (list sums shrink to the exact single-element witness), `Gen::float` with a simplest-first specials pool, and the **failure database** — shrunk counterexamples persist in the cache and replay before any random case on every later run, workers included. Narrow-range refinement (D-069, condition evidence-tested): ranges no wider than one unit use 65,536 evenly spaced points instead of the dyadic fraction — the probe's [0, 1e-6] went from 2 distinct values (0% falsification against a 60%-of-range failure region) to 15,366 (52%), interior negatives of zero-straddling narrow ranges became reachable, shrink pins untouched; full IEEE-754 lex encoding declined on those numbers. Failure-database **pruning** (D-071): a key whose stored sequences all replay clean on a passing first attempt is dropped at run:finish (flaky passes never prune; inert entries survive), and a complete run — the new default-omitted `complete` flag on run:finish, true only when nothing narrowed or halted the plan — also sweeps keys whose test no longer exists, worker-transparently | D-039/D-040/D-069/D-071 |

## Coverage subsystem

| Slice | Shipped | Records |
|---|---|---|
| 1: line coverage | **Opt-in by design** (`--coverage`, `--coverage-clover <file>`; no flag = zero overhead — a driver is an install decision and a per-test window costs real time). Runtime driver detection: pcov preferred, xdebug fallback, no-driver failure names the per-platform install commands. Per-test collection scoped to `source(include:)`; `--parallel` merges worker artifact files (bulk data, not events — the NDJSON schema is untouched). Console summary + Clover XML. Every run refreshes the **observed-edges map**, seeded one-hop into the `--changed`/`--related`/`--watch` impact graph: measured on Crucible itself, a statically-invisible `require` went from 0 selected test files (false negative) to exactly the 7 that execute it | D-041 |
| 2: per-test line maps | Every coverage run also writes `{cacheDir}/coverage-lines.json` — test id → file → executed lines, project-relative, versioned. `TestLineMap::testsCovering(file, line)` is the mutation query, answered live on Crucible's own suite (the four tests exercising a given line, exactly), sequential and `--parallel` alike; the impact map is now a projection of this one collection | D-047 |
| 3: the DeFlaker hint | A **fresh failure that executed none of the changed files** is named as likely flaky/environmental (Bell et al., ICSE 2018: 95.5% recall, 1.5% false alarms, no reruns) — one intersection over the line map and a `git diff`, nothing newly collected. Sound by construction: repeat failures, own-file edits, and coverage-unobservable PHP changes all silence the check rather than guess; advisory only, outcomes and exit codes never move. Plus `artisan test --coverage`/`--coverage-clover` forwarding through the Laravel bridge | D-048 |
| 4: branch coverage | `--coverage-branch` (xdebug territory by fact — pcov cannot; the no-driver message names the exact invocation): `CoverageDriver::stop()` returns a `CoverageWindow` (lines + branches), a branch = one xdebug basic block, covered when entered; branch data merges any-hit-wins across `--parallel` workers via one new manifest bool. Console gains per-file `branches x% (n/m)` columns + the Branches total; Clover's `conditionals` metrics fill from the same data | D-062 |
| 5: report tail | `--coverage-cobertura <file>` (the GitLab/Jenkins/Azure schema — classes packaged by directory, paths relative to the declared root, branch data as line-level `condition-coverage`) and `--coverage-html <dir>` (Crucible-native: self-contained static directory, inline CSS, zero scripts — index with per-file bars, annotated source pages with covered/missed/dead line classes and branch badges) | D-062 |
| 6: covers-metadata enforcement | Oracle-pinned parity (six probes): `requireCoverageMetadata` → risky without any Covers/Uses claim, with or without a coverage run; `beStrictAboutCoverageMetadata` (also CLI `--strict-coverage`, the oracle's flag) → risky naming the stray classes; `CoversClass` filters the aggregate contribution, `UsesClass` extends execution never contribution, `CoversNothing` satisfies + contributes nothing + exempt; risky discards coverage, failing keeps it. The mechanism is DEMOTION (out-of-claim hits → executable-missed) because the oracle keeps denominators (0/3, not 0/0). Two truths on purpose: the aggregate follows the covers claim; the per-test map keeps observed execution so impact/mutation never inherit false negatives. Builder knobs + migrate-config mapping, all riding the worker manifest | D-063 |
| Mutation query index | `crucible mutation-index` emits, as JSON, the inverse of the per-test line map joined with the result cache's timings: for every covered source line, the tests that ran it **fastest-first** (untimed last, ties by id — deterministic, replayable). The read-only half of mutation interop — a mutation tool loads it to run a mutant's covering tests cheapest-first and stop at the first kill. Assembled from data already recorded (`--coverage` line maps + result-cache durations); no line map present fails naming `--coverage`, no overhead on normal runs | D-077 |
| **`crucible mutate`** — mutation testing over the covered source. A token-based catalog (arithmetic, comparison, logical; each a swap table keyed by exact token text, arity-preserving so every mutant is syntactically valid, source rebuilt byte-exact) generates mutants; each runs against its D-077 covering tests fastest-first, stop-on-first-kill; the report gives the escaped mutants (the actionable gaps) and the MSI. **Warm by default** — a `pcntl_fork`ed child loads the mutant via a prepended autoloader on a unique temp path (opcache-clean, no invalidate) and runs the covering tests in-process; the parent discovers and generates but never runs, so the source stays unloaded and every mutant is warmable. **Fail-soft** where the platform cannot fork: `isSupported()` routes every mutant through a cold `crucible --worker` (`proc_open`, no pcntl) instead — degrading in speed, never correctness, never a crash. A staleness guard warns when coverage predates the source it maps. Proven warm on a scratch project (`MSI 50.0%`) and on Crucible's own source (291 mutants, real gaps found) | D-082 |

## Snapshot testing

| Slice | Shipped | Records |
|---|---|---|
| Core | One engine assertion for every dialect: `assertMatchesSnapshot()` (phpunit + doctests), `->toMatchSnapshot()` (pest/crucible), the canonical Exporter as serializer. **Explicit by principle**: a missing snapshot fails and names `--update-snapshots`/`-u` — values are never recorded as a side effect of a normal run. Committed `__snapshots__/*.snap` files beside the tests (collision-proof indented format, editor-trim tolerant, merge-on-save so filtered updates keep unvisited keys); mismatches render the full stored-vs-actual line diff; works under `--parallel`; the watch loop's `u` key records on demand | D-042 |
| Console counts | `-u` runs print `Snapshots: N created, M updated.` — per-attempt tallies ride `test:finish` as a default-omitted payload (golden schema untouched), a listener sums worker-transparently, and a nested harness run cannot leak its counts onto the outer attempt | D-066 |
| Obsolete pruning | A **complete** `-u` run (run-completeness on run:finish: nothing narrowed the plan, every planned test finished) deletes stored entries no test visited — visited keys ride `test:finish`, a supervisor-side listener unions them across workers, and screenshot images, stale actuals, diff pages, and emptied directories go along; snap files whose owning test was deleted are removed whole. Abort-safe: a file is untouched unless every test that owns it ran to completion (a failed body may have died before a later snapshot call; a skipped test never reached its own). A filtered `-u` still updates only what it ran | D-071 |
| Inline snapshots | The expected value lives in the test source, not a `.snap` file: `assertMatchesInlineSnapshot($value, $expected)` and `expect($value)->toMatchInlineSnapshot($expected)`. `-u` rewrites the source to record it — a token-precise, argument-position-aware splice (preserving the value argument of the `assert*` spelling), buffered and applied bottom-up at run end so a multi-line **nowdoc** never shifts a not-yet-applied call; a file with no recorded snapshot is byte-untouched. Same explicit-recording principle (a missing value fails and names `--update-snapshots`) and same reused engine (Exporter, ambient context, created/updated counts). Recording is sequential-run only — comparison works everywhere, but a `-u` that must record under `--parallel` fails naming the constraint rather than racing a shared file | D-076 |

## Static analysis

| Slice | Shipped | Records |
|---|---|---|
| PHPStan extension | Ships **inside the main package** (`phpstan/extension.neon` — one `includes:` line to wire, `crucible phpstan-init` writes or conservatively updates the config, deriving `paths:` from crucible.php). Assert narrowing as pure condition translation into PHPStan's own TypeSpecifier (`assertNotNull` narrows like `if !== null`; instanceof, same, count, empty, list, the whole is-family; both call spellings; named arguments normalized upstream). Analysis-time compat aliases via a loadability-guarded bootstrap — the Laravel/Larastan story with phpunit removed from vendor. Dogfooded: the repo analyses itself through its own extension, 17 narrowing guards deleted; the alias half pinned black-box through the real phpstan binary | D-049 |
| Dialect analysis | `.pest.php`/`.crucible.php` files analyse at level max: `$this` inside test/hook/check closures follows the file's `uses(...)` (dynamic closure-this extensions + a token-scan uses resolver, PestTestCase default), higher-order chains and expectations stay fully typed (class-reflection extensions for the __get/__call grammar), dynamic suite state analyses as the crate the runtime declares. Dogfood: this repo's excludePaths shrank from five dialect entries to one deliberate gap-exerciser | D-050 |
| Property typing | `Gen<T>` generics across the whole factory/combinator surface (map/suchThat carry T; a mapped-filtered draw types as exactly what the closure chain produces), and `forAll(Gen<int>, Gen<string>)->check(fn)` closures get their per-position parameter types recovered from the fluent chain — the signature variadic generics cannot express. Pinned black-box with byte-exact dumped types | D-051 |
| lint-inline | `crucible lint-inline`: every `@crucible` doctest re-homed into a shadow file (same namespace, InlineBuilder's extraction grammar, line-mapped), analyzed by the real PHPStan through the extension at level max, findings reported at their origin `file:line`, exit 1 when any. Origin sources are scanned, not trusted to autoload. Proven both ways live: own doctests clean; a deliberately wrong doctest = exactly one finding at its line | D-052 |
| Leftovers settled | Directory-scoped `uses()->in()` resolves: the resolver token-scans ancestor Pest.php chains and applies the runtime's exact rules (file-local wins, last matching scoped class wins, PestScopes glob semantics) — pinned black-box with a fixture tree. The `property()` dialect sugar types its closure from the same-call generators, and `PropertyParameterRule` reports declared closure parameters that cannot accept their generator's production (`crucible.propertyParameter`/`crucible.propertyArity`) — wrong at the keyboard, not at the first drawn case. Dataset-row closures inside `with([...])` stay blocked upstream (parameter-level extension points only), carried as line-anchored explained ignores | D-067 |

## Browser testing (engine tier)

| Slice | Shipped | Records |
|---|---|---|
| Protocol client | Real browsers driven from **pure PHP** — `playwright run-driver` over stdio (4-byte-LE + JSON frames, the same channel every non-JS Playwright port uses), no Node-side client, no Composer dependency, transport behind an interface (WebDriver BiDi = recorded re-open trigger). **Default OFF as architecture**: the three-state config gate lives at the single point the tier may touch Node — not-enabled → named error citing the enabling line, enabled-but-uninstalled → named error with the exact npm commands (nothing ever auto-installs ~150MB of browsers), explicitly-disabled → deterministic skip | D-053 |
| Page surface | The Pest selector grammar (visible text / CSS incl. bare element names / `@data-test`; form fields try name→id→data-test) and interaction vocabulary (`click press keys fill type typeSlowly append clear check uncheck radio select hover` + reads `text attribute value content url script` + `resize waitFor wait`) — every method one probe-pinned frame call, fluent chains throughout | D-054 |
| Assertions | ~55 checks across title/text/script/source/form/attribute/presence/URL/health families, all landing in the ordinary Assert machinery (counts, formatting, fail-fast identical to non-browser tests) | D-055 |
| Environment simulation | 24 device presets (11 from Playwright's own 207-descriptor registry with real user agents; 13 registry-absent devices carry honest Crucible viewports, deliberately no invented UA), 13 city presets (geo+timezone+locale as one bundle), dark mode, per-field overrides — device → city → explicit precedence, all context-creation wire params | D-056 |
| Shared-state server | The Laravel-fakes contract solved architecturally: a dependency-free HTTP/1.1 server INSIDE the test process, pumped from the driver transport's select loop — page loads are served while PHP waits for the navigation reply. One loop, one shared world: test-side mutations visible to the next request, request effects visible to the test, in-page fetch() round-trips — proven framework-free; `RequestHandler` is the framework seam | D-057 |
| Health checks | Oracle-pinned semantics (probed black-box against the real plugin): `assertNoConsoleLogs` = log-type entries only (even `console.error` passes it), `assertNoJavaScriptErrors`/`assertNoSmoke` = uncaught page errors, `assertNoAccessibilityIssues` = axe-core at serious+critical (the incumbent's filter) loaded from the user's node_modules — Crucible bundles no third-party code. `assertScreenshotMatches` rides the snapshot engine (content hash, `--update-snapshots` discipline); `headed` config knob | D-058 |
| Dialect exposure | `visit()` in the pest dialect via the ambient `Browsing` runtime (the Snapshots pattern: one session+browser per process, one fresh context per visit, contexts closed at test end); `->browser(enabled: false)` → deterministic skip; failure screenshots saved beside the test with the path in the failure message; `--browser`/`--debug` CLI overrides | D-059 |
| Interaction tail | drag/attach/withKeyDown/withinFrame/pressAndWaitFor/submit/waitForKey, each probe-pinned against the incumbent then landed as one-call Page methods (`withinFrame` scopes the SAME Page surface to the child frame guid). Two better-than-incumbent pins recorded: `attach` ships `setInputFiles` payloads (the incumbent's localPaths dies on a stdio driver), `submit` performs a real `requestSubmit()` (the incumbent navigates to the bare action URL, dropping the form data — pinned three ways) | D-064 |
| Fan-out + visual diff + parallel | `visit([...])` → `PageCollection` (every call fans out, failures attribute per page, conditional return types keep `visit()` fully typed); `Snapshots::matchScreenshot` stores the reference PNG on `--update-snapshots` and a mismatch writes `actual.png` + a dependency-free `diff.html` (side-by-side + mix-blend-mode difference overlay); `--browser`/`--debug` ride the worker manifest so parallel matches sequential | D-064 |
| Framework bridge | `->browser(requestHandler: X::class)` — relative `visit()` URLs served by one `InProcessServer` in the test's own process through the configured `Server\RequestHandler` (late-watched by a running session when needed). The Laravel bridge (`BrowserKernelHandler`, ~90 lines over D-057's machinery) asks the booted container for the HTTP kernel per request — validated in a real Laravel 13 app: `config()` mutations and `RefreshDatabase` factories demonstrably reach the served pages, sequential and `--parallel`, real Chromium. The bed also caught and fixed a real coexistence bug: the binary now honors the Composer bin proxy's `$_composer_autoload_path`, so the CONSUMING project's `InstalledVersions` answers the D-019/D-060 alias questions | D-065 |

Verified: 35+ browser tests drive real Chromium end-to-end inside the standard suite
(skipping deterministically where no Playwright install exists — the conformance
suite's phpunit-main policy); every wire shape recorded from probe batteries, every
health semantic from oracle runs; the shared-state contract proven framework-free in
the suite and kernel-backed in a real Laravel application.

## Mockery-compatible mocking (doubles growth half)

_Goal (user decision 2026-07-16): replace pest+mockery with Crucible. Pest ships no mocker and
its docs recommend installing Mockery; the shipped scope is exactly that documented
recommendation — the Pest mocking chapter runs natively, `composer require mockery/mockery`
unnecessary. Spec: `spec/mockery-api.md`, pinned black-box against mockery 1.6.12 (probe
batteries 1–8); spies/partials/statics/Laravel-bridge are ditched by decision (pinned
reference only), and every unimplemented spelling answers with a named error._

| Slice | Shipped | Records |
|---|---|---|
| M2 core grammar | `Mockery::mock()` (anonymous, class/interface incl. undeclared, comma-interfaces, quick-definition arrays, constructor args), shouldReceive/shouldNotReceive/allows/expects + the andReturn*/andThrow sugar, full count vocabulary — as spellings over the one state brain: `DispatchStrategy::FirstDeclared` (declaration order wins, exhaustion falls through, **every count violation settles at close** — each oracle-pinned, each opposite the PHPUnit posture), Mockery equality (loose scalars, identity objects), ambient `MockeryContainer` settled inside the same `verifyTestDoubles` window as every other double (`Mockery::close()` = idempotent spelling), D-019 auto-aliases (`Mockery`, exception taxonomy, `MockInterface`) runtime + PHPStan bootstrap, §15 configuration toggles | D-060 |
| M3 matcher algebra | The full §4 surface — any/type/on/pattern/ducktype/subset/contains/hasKey/hasValue/capture/not/anyOf/notAnyOf + withArgs/withNoArgs/withAnyArgs/withSomeOfArgs — each factory a spelling over an existing Constraint; five thin new constraints where none existed; one seam on the brain (`withArgumentList`: one constraint over the whole argument list). The oracle's asymmetric strictness pinned verbatim: contains loose / hasValue strict, anyOf strict / notAnyOf loose, not strict, subset recursive with the loose flag; `type()` by the `is_{t}()` function-existence rule else instanceof at match time; predicates must return `=== true`; `capture` assigns by reference during the match attempt. The two upstream crashes (contains on non-array, pattern on non-stringable) are clean no-matches | D-061 |

| Conformance lane | Fixture 18-mockery runs the M1–M3 pins against the REAL mockery 1.6.12 + its PHPUnit 13 (`conformance/mockery-oracle.php`, per-fixture oracle switch) and against Crucible's grammar through the D-019 aliases — identical outcomes and exit codes. First run caught two things: the `MockeryPHPUnitIntegration` trait name now aliases onto a no-op (settlement is native), and an unmet expectation settles as an ERRORED test on the modern host — D-060's failure-classification was overruled by the oracle (`InvalidCountException` re-parented onto the Mockery taxonomy) | D-066 |

Verified: 43 semantics tests mirror the probe batteries one-for-one, and the
conformance lane pins the shared surface against the real library.

## Extension surface

_The seam for third-party tools, built on the D-009 event stream. The **artifact model**:
a plugin presents typed **facts**, and Crucible tests them — the verdict, message, and exit-code
vote are always Crucible's. A check is not a test: it tallies separately, never enters the file
tree or the shard hash, and a failing/errored check votes the exit code with a **named reason**,
never a bare non-zero._

| Tier | Shipped | Records |
|---|---|---|
| Command gate (shell) | `->command('larastan', ['vendor/bin/phpstan', 'analyse'])` — an external tool orchestrated after the suite, inside the run bracket. Crucible tests the leanest artifact, its **`ExitStatus`** (zero passes, non-zero fails, killed/unstartable errors); the tool's own output streams verbatim, never parsed. Exit code is the one cross-tool contract that survives version bumps. `check:finish` events, tallied separately, orthogonal to the D-071 `complete` gate | D-072 |
| PHP-native extension (Check role) | `->extension(new PhpcpdCheck(paths: ['src'], minTokens: 70))` — a typed plugin instance, run in-process. Composable **role interfaces** dispatched by `instanceof` (`Check` today — inspect the project once after the suite; subscriber/reporter roles land with their consumers). A check presents a **`Claim`** (the operands it observed — `actual` vs `expected` — plus failure detail); Crucible tests identity and owns the verdict. A throwing check errors with its message, never crashes the run. **Proven by porting phpcpd-next**: its duplication detector runs headless as a `Check`, fails the build with the clone locations and exit 1, green at exit 0 when clean | D-078 |

## JavaScript testing (Vitest)

| Shipped | Records |
|---|---|
| `->vitest('resources/js')` in `crucible.php` folds a JavaScript suite into the same run: a normal `crucible` spawns `vitest run --reporter=json` after the PHP suite and **translates each JS test onto the one NDJSON stream** as a first-class `test:finish` — same tree, tally, report, and exit code, one command for the whole stack. Orchestration, not reimplementation: the translator is pure and defensive over Vitest's Jest-compatible JSON (status→outcome, ms→seconds, failure messages carried). The count folds into `RunSummary` via `plus()` **after** the D-071 completeness gate is computed on the PHP plan, so JS tests never touch completeness or the shard hash. A suite whose vitest cannot start reports one errored test — never a silent pass. Proven by folding a real 369-test Vue/Vitest suite in beside the PHP tests, green at exit 0 | D-079 |
| **Cross-stack impact selection**: under `--changed`/`--related`, a changed file inside a Vitest suite narrows that suite from `vitest run` to `vitest related <files> --run` — Vitest's own module graph picks the JS tests, symmetric to the PHP tier's `ImpactSelection`. Deletions widen every suite to a full run; a suite with no JS change is dropped but named. An affected JS suite keeps the run alive even when **no PHP test is** (a changed `.vue` with no PHP dependents), folding in through the normal after-tests bracket. Proven end to end: `--related` a source file narrowed a 369-test suite to the 38 dependent tests at exit 0; an unrelated change dropped the suite ("No tests are affected"); a PHP impact run with no Vitest configured was unchanged | D-080 |
| **Watch-loop integration**: `crucible --watch` now watches each configured Vitest directory (skipping `node_modules`, the JS analog of `vendor`); a JS edit re-runs through `--related` — where D-080 hands it to `vitest related` — instead of widening every non-PHP change to a full run, and a red JS test is sticky across edits like a red PHP one. JS test paths are reported relative to the working directory so they round-trip through `--related`. Proven by driving the real loop: touching a source file under a 369-test Vue/Vitest suite triggered a narrowed re-run (`Tests: 38`) with no full-suite bail. The browser tests visiting a changed `.vue` remain a separate future slice | D-081 |

## Developer loop

| Shipped | Records |
|---|---|
| **Documentation that is executed**: `MANUAL.md` covers the framework start to finish and `examples/` is registered as a **test suite**, so every documented sample runs on every invocation and cannot drift — it caught a wrong `expect()` chain in this manual's own first draft. Examples are excluded from Pint so they read the way a user would write them rather than the way Crucible's source is styled. README rewritten for someone who has never seen the project | D-090 |
| **Documentation that cannot drift**: `HELP.md` documents every option the parser accepts, grouped by intent; a test reads the option list out of the parser and fails when one is missing from `--help` or the manual, and fails the other way when the manual names an option the parser would reject. **CI** runs the same gate off the author's machine in three jobs — `composer check`, conformance against real `phpunit`/`mockery` installs, and the browser tier, which builds all three oracles and then asserts **nothing skipped**, because a browser test that quietly skips is a green job proving nothing | D-089 |
| **Architecture rules** (`arch()`): state the shape the code must keep, and let it fail like any other test when it drifts. `expect()` targets by namespace or exact name (`*` within a segment, `**` across, a bare prefix means everything beneath), `ignoring()` subtracts, and the universe is the configured `->source()` — so vendor and tests are outside a rule by construction. Dependency rules (`toUse`, `toOnlyUse`, `toUseNothing`, `toOnlyBeUsedIn`) read the same `ReferenceScanner` the impact graph uses and are scoped to your own code, so no rule needs a whitelist of the standard library; plus `toUseStrictTypes`, `toBeFinal/Readonly/Abstract/Interfaces`, `toExtend`, `toImplement`, `toHaveSuffix`. A rule matching **no** class fails, as does one stating no expectation — a renamed namespace must not leave a green test enforcing nothing. Proven against Crucible's own source, which now guards its own layering | D-088 |
| **`--profile`**: the slowest tests of the run, each with its **share of total runtime** — the number that decides whether a slow test is worth an afternoon. A pure event-stream listener over durations the scheduler already records, so nothing new is measured; retries count as they ran. **`--dirty`**: run only the tests affected by uncommitted work — `--changed` resolved against `HEAD`, reusing the git reader that already reports staged, unstaged and untracked files. Neither takes a value; the git error path names the flag actually typed | D-087 |

## Browser round-trips

| Shipped | Records |
|---|---|
| **Livewire round-trip helpers**: `wire()` reads a component's state, `assertWireSet()` checks one property (named after Livewire's own server-side `assertSet()`), and `wireClick()` clicks then waits for the update cycle it starts. **No recorder is needed** — Livewire rewrites `wire:snapshot` in the DOM on every round trip, the exact opposite of Inertia's `data-page`, a finding that came from running a real Livewire 4 app rather than reasoning about it. Proven against `livewire-oracle/`, a real Laravel + `livewire/livewire` the test boots itself: a click waits out a deliberate 600 ms server delay and sees `count:1`; neutering the wait fails that test with `0`. That same exercise exposed a silent defect in the settle primitive — subscribing to network events inside the wait missed the `request` an already-dispatched click had fired, so the page looked idle; `Page` now subscribes at construction | D-086 |
| **Inertia assertions**: `assertInertiaComponent()`, `assertInertiaProp()` (dot notation, so `users.0.name` resolves), and `inertiaPage()`, which returns null for a non-Inertia page rather than reporting a failed match. Inertia keeps the current page in its client adapter and **never** updates the server-rendered `data-page` on a client-side visit, so the state is captured from the library's documented `inertia:navigate`/`inertia:success` events by a recorder installed with `BrowserContext::addInitScript()` **before the application boots** — a listener added at assertion time would have missed a visit that already completed. `data-page` remains the fallback, correct until the first visit. Proven against a **real `@inertiajs/core` 3.6.1** in `inertia-oracle/`: a real `router.visit()` over an `X-Inertia` response is seen as `Users/Index` while the same test asserts `data-page` still says `Home/Index`; removing the recorder fails that test with exactly that mismatch | D-085 |
| **Network settle** (`waitForNetworkIdle()`): waits until the page stops talking — no request in flight for a continuous quiet period — on the driver's own `request`/`requestFinished`/`requestFailed` lifecycle, which flows only once subscribed (probe-pinned), never a page-side `performance` heuristic. Deliberately not `response`: a request that fails must end the wait it started. The quiet period is what makes it usable — "nothing in flight right now" is true a millisecond after load and between any two requests, so a bare check sails past a handler firing 50 ms later, the exact shape of an Inertia visit or a Livewire update. A page that never goes quiet is a **named failure**, never a silent pass. Proven through real Chromium against a real server — a fetch starting 150 ms after load, a page fetching every 30 ms, a 404 that ends its own wait — then sabotaged to confirm the tests fail when the wait does nothing | D-084 |

## Impact selection beyond the graph

| Shipped | Records |
|---|---|
| **Retrigger endpoint**: `->retrigger()` lets whoever already knows what changed push a change set into `crucible --watch` — a bundler plugin, a build step, a git hook — instead of Crucible reconstructing one from build artifacts it would have to understand. **Off by default**; when on, watch binds `127.0.0.1` on an ephemeral port (fixed port available) and writes the URL, token included, to a **hot file** whose presence is the liveness signal, the same contract a Vite dev server uses. The payload is **paths only** — never a filter or anything command-shaped — and lands on the same router the rules feed, so nothing downstream changed. Reuses the browser tier's `InProcessServer` and joins the `stream_select` the loop already runs, so a push wakes it at once rather than on the next tick; binding failures are fail-soft. `integration/` ships a dependency-free node helper and a Vite plugin, plus the wire format so any producer can speak it. Proven by driving the real loop: a push from node ran the browser group at `Tests: 1` **without the file being touched on disk**, `curl` of the documented contract selected the i18n test, a wrong token got `403`, and killing the session removed the hot file | D-083 |
| **Declared impact rules**: `->impactRule('resources/js', ['browser'])` in `crucible.php` states that changing these files puts these test groups in doubt. The dependency graph resolves *class references*, so anything reached by convention, path, or at runtime is invisible to it **whatever its extension** — assets, but equally Blade templates and `lang/*.php`, which end in `.php` and are referenced by nobody. Every changed file is offered to the rules before the PHP gate; a wildcard-free pattern is a prefix, so naming a directory covers everything beneath it. Rules are **additive**: they union with the graph's own selection and can never remove from it, so a missing rule is never worse than declaring none, and a rule matching nothing leaves the graph's answer unchanged. A rule naming a group no test carries is **named**, not silently ineffective. Proven end to end: a `.vue` change narrowed 3 tests to the 1 browser test; a `lang/*.php` change selected the i18n test the graph cannot reach; an unmatched file still reported "not considered"; a typo'd group reported "carried by no test" | D-083 |

## Migration tooling

| Shipped | Records |
|---|---|
| **`crucible compat-check`**: runs a project's real, installed `phpunit/phpunit` alongside Crucible and diagnoses any test the oracle passes that Crucible fails — usually a test asserting PHPUnit's own internals (file layout, internal dispatch-method name) rather than real behavior, not a Crucible bug. `--auto-fix` rewrites anything matching a small, explicit, individually-oracle-verified pattern table (vendor-path stack-trace assertions, both at the immediate call frame and weakened correctly for a non-immediate one; a PHPUnit-only internal filename with no Crucible equivalent; a composite `assertEquals()` against an array literal with a coupled value nested inside one key, resolved by dropping only that key and keeping the rest as direct equality checks) — token-based (`PhpToken::tokenize()`, no AST dependency), never guessing at anything outside the table. `--revert` restores every touched file from a full-content backup. Verified end to end against a real Monolog 3.9.0 benchmark: `--auto-fix` closes all 5 originally-drifting tests with zero manual intervention, and `compat-check` alone then reports "No drift" — 1153/1153 passing on both engines, tool-confirmed | D-092 |

## Reporting: content model and extensibility

| Slice | Shipped | Records |
|---|---|---|
| Content AST | `RunModel` replaces five independently reimplemented file-grouping/problem-classification blocks across the 7 reporters with one shared value object (D-018's JUnit granularity kept as the one deliberate exception — a documented decision, not a duplication). Built the same session, on top: a `Document`/`Block` content AST — 9 block types (`Heading`, `Paragraph`, `BulletList`, `Badge`, `ProblemList`, `ProportionBar`, `RankedList`, `FoldingTree`, `TileGrid`) with one renderer per output format (Console/Markdown/TestDox/Pdf), replacing each reporter's own bespoke formatting logic. `PdfWriter`'s low-level mechanics (fonts, WinAnsi, geometry, xref/trailer) split out to `PdfPrimitives`; Markdown reached all 9 block types the same day | D-091 |
| Plugin architecture | Report formats, subscribers, and progress views are now registered plugins — class-string + `#[Attribute]` + reflection, the same shape `extension()`/`CommandGate` already use, not hardcoded dispatch. `GenericReportWriter` replaces `PdfWriter`/`MarkdownWriter`'s two hardcoded, one-per-format listeners with a single writer driven entirely by the registry; Crucible's own PDF/Markdown formats, JUnit subscriber, and console/testdox/teamcity progress views are pre-seeded through this identical path, overridable by calling `->reportFormat()`/`->subscriber()`/`->progressView()` again with the same key. `crucible extensions` introspects all three registries — `list`/`detail`/`--preview`, the last a live, code-driven render against a fixed sample run, so a plugin's actual output is never something you have to trust documentation for. Four new block types support the richer PDF this enables: `Image` (embedded JPEG), `Svg` (vector diagrams/logos), `PageBreak` (cover composition), `Toc` (table of contents with page numbers) | D-098 |

## Real-world compatibility hardening

_Each entry below traces to a real, unrelated project's own test suite run through Crucible
unmodified — not a fixture written for this project. The pattern that kept recurring: a real
PHPUnit-namespaced object, un-aliased because the real `phpunit/phpunit` is genuinely installed
(D-019's coexistence policy), silently fails an internal `instanceof`/`ofType()` check written
against Crucible's own class only._

| Slice | Shipped | Records |
|---|---|---|
| Pest plugin proxies | `Pest\Laravel\*`/`Pest\Livewire\livewire()` — unavailable because the real plugin packages hard-require `pestphp/pest` itself, which can never coexist with Crucible's dialect. Closed as one-line proxies onto `CurrentTest` (a `set()`/`get()` holder scoped per test, reflection-dispatched to bypass the real methods' `protected` visibility), mirroring the real packages' own implementation read from their installed source, not guessed | D-093 |
| Snapshot trait mixing | `Spatie\Snapshots\*` — reused `TraitComposer`'s existing trait-mixing machinery (already built for `pest()->use()`) rather than new architecture, plus a fix for `eval()`-generated classes reporting the wrong file/snapshot identity via reflection. Closing this properly surfaced three more real engine gaps, none Snapshots-specific: `MetadataParser` never recognized real PHPUnit's own `#[Before]`/`#[PreCondition]`/`#[PostCondition]`/`#[After]` attributes; the Pest dialect never invoked hooks at all (`HookPlanner` extracted, now shared with the PHPUnit dialect); `TestRunner`'s outcome classification didn't recognize real PHPUnit's `SkippedWithMessageException`/`IncompleteTestError` either | D-094 |
| Dataset collision + real `expectException()` | A Pest dataset composed from multiple `yield from` generators collapsed ~400 rows to a handful — implicit int-key collision, fixed to match real Pest's own key-preservation rule (`iterator_to_array($generator, preserveKeys: is_string($generator->key()))`) exactly. Real PHPUnit's own `$this->expectException()` family, set on a real PHPUnit-descended `uses()` class, was never verified — `PestBuilder` never delegated to real PHPUnit's own runner. `spatie/laravel-data`'s suite went from 1054 to the full **1338** tests real Pest collects at 4.23.0, 1324 of them passing with 0 failures (the rest skipped or incomplete); a side-by-side run of real Pest at that same ref has not been made, so the tally is matched, not yet the verdict | D-095 |
| Broader `instanceof`/`ofType()` audit | Three more instances of the same root cause, each confirmed with a real repro before fixing: assertion failures from a real, un-aliased PHPUnit `TestCase` misclassified as Errors instead of Failures (`RealPhpUnitOutcomes::isFailure()`); real PHPUnit's `Covers*`/`Uses*`/`Requires*`/`Group`/`Depends`/`DataProvider`/`TestWith`/`Exclude*Backup` attributes silently no-op'd (`RealPhpUnitAttributes`, one generic reflection-driven translator instead of 20+ hand-written mappers); a crash found investigating the above — explicit `->phpunitCompatibility(true)` opt-in with the real package installed also aliases, but the existing hook-attribute guard only checked "is the package installed," not "is aliasing actually active" (`PhpUnitCompatibility::isLoaded()`) | D-096 |
| Constraint visibility | A third real-world benchmark, `phpcpd-next/phpcpd`, chosen because it exercises a real custom PHPUnit `Constraint` subclass — a pattern neither prior benchmark used. Its `DuplicationConstraint::matches()` is `protected`, matching real PHPUnit's own declared visibility; Crucible's own `Constraint::matches()` was `public` (needed internally — ~20 call sites outside the class hierarchy call it directly), so once aliased in, PHP's forbid-narrowing-on-override rule fataled on class load. Fixed by matching real PHPUnit's visibility exactly; every one of Crucible's own ~35 concrete subclasses already redeclares `matches()` `public` (a legal widening), so internal callers are unaffected — verified empirically against PHP's own protected-access rules, not assumed. `phpcpd-next/phpcpd`'s own suite: **201/201**, matching real PHPUnit's `OK (201 tests, 444 assertions)` — measured against an untagged commit that predates the repository's `tests/_guard.php`, which blocks the suite at every tag from v1.0 to v1.3 (the cost of an unpinned ref, recorded in `benchmarks/manifest.json`). **Superseded, not withdrawn:** the case is pinned to v1.4 now, where the guard is gone and the same suite is 271 tests — see *The proof*. The 201 figure remains what was measured at that older commit | D-097 |

## Pre-release audit: proving what was only asserted

| Shipped | Records |
|---|---|
| The complete assertion surface — all 176 PHPUnit 13 `assert*` methods, the last 45 built after D-070 declined them; fixture `19-assertion-tail` runs 98 cases through both engines | D-099 |
| Conformance keyed by file, not method name — same-named methods in different classes no longer collapse into one comparison | D-099 |
| Clover, OpenClover, Cobertura, Crap4J and JUnit at full shape parity with the incumbent's writers; four of the five were wrong, Clover declaring `loc="0"` for every file | D-100 |
| Per-test assertion counts, source file, line and declaring class in the JUnit report — a CI failure now navigates back to the test | D-100 |
| Coverage attribution corrected: trailing-newline line counts, method closing braces, method ranges ending at the brace, and hits from tests that never reached a verdict | D-101 |
| A value probe beside the shape probe — every number the reports carry, compared against the incumbent | D-101 |
| TeamCity service messages at full parity: flow ids, per-file suites, location hints, durations and details | D-102 |
| `--coverage-php` held to portability, self-description and agreement with its own run, rather than to a shape that would mean impersonating another library's classes | D-102 |
| Pest 5's value matchers implemented against the running engine rather than against their names — `toBeSlug` asks whether a slug *can be made*, not whether one is already there | D-103 |
| Eleven type-guarded matchers decline a wrong-typed subject instead of answering about it, closing 373 cells where Crucible read green and the incumbent reads red | D-104 |
| The cast family judged from the answer rather than the internals: 36 more false-green cells, found by widening the *subject* axis instead of the matcher axis | D-105 |
| `Quirk::StringifiedSubject` split into the two populations it conflated — a real incumbent bug earns a quirk, a gap in Crucible is filled by default | D-106 |
| The matcher corpus travels by `require`, so the value axis is no longer bounded by what `var_export()` can render | D-107 |
| The verdict classification held in one place instead of six — the drift code is what every parity claim rests on, and it is code written as text | D-108 |
| Two of the three quirks removed by composing the primitive: measured, there was no incumbent bug there to restore | D-109 |
| **No quirks at all.** 3,344 cells over 44 matchers and both forms, answering exactly as Pest 5.1.1 does, with nothing to opt into | D-110 |
| Pest coexistence: the asymmetry is PHP's own — a class surface can be aliased conditionally, a global-function surface cannot — and the way round it is not loading the names | D-111 |
| A pest build that declares nothing is not a pest file: the discovery-level false green that ran 64 of 1,926 tests and exited 0 | D-112 |
| A covers target that cannot load resolves to nothing, like one that does not exist — autoloading a class whose parent is absent no longer throws out of the loader | D-113 |
| `compat-check` will not call a vacuum agreement: an oracle that collected nothing stopped printing the same green as real parity | D-114 |
| The oracle is the binary that owns the suite — `vendor/bin/pest` where pest is installed, `vendor/bin/phpunit` otherwise | D-115 |
| Pest's classic-class rows recovered into the comparison: phpunit refuses a pest *suite*, but not a classic *file* handed to it by path | D-116 |
| On the real project, 3.3% of the suite is comparable — reported as the finding rather than as a pass | D-117 |
| The incumbent's own event stream read where JUnit loses the file, lifting D-117's ceiling of 64 comparable tests | D-118 |
| An uncatchable compile fatal is refused before `eval()`, in Crucible's own words: reproducing a verdict is fidelity, reproducing a crash is not | D-119 |
| A duplicate composed test name is refused as the incumbent refuses it — an explicit description no longer files two tests under one id | D-120 |

## 1.0.1

| Shipped | Records |
|---|---|
| Hook order matches the incumbent: `#[Before]` runs before `setUp()` and `#[After]` after `tearDown()` at the default priority, the after phases sort by descending priority, ties fall as the incumbent's do, and `assertPreConditions()`/`assertPostConditions()` exist and run. A trait's `#[Before]` reset no longer wipes what `setUp()` wired; fixture `09-lifecycle` holds the whole sequence against the real runner | D-121 |
| `TestCase::transformException()` exists and is applied as the incumbent applies it, so Orchestra Testbench test cases load instead of failing discovery with a fatal error | D-122 |
| `PHPUnit\Framework\Constraint\LogicalNot` is aliased, so Laravel's `assertDatabaseMissing()` runs, and a framework constraint's failure reads as the incumbent's sentence, negated without touching the data it quotes | D-123 |
| The `phpcpd-next/phpcpd` benchmark moved from v1.4 to v2.0, its latest release, and re-measured on 1.0.1: 710 of 710, against the incumbent's `OK (710 tests, 55330 assertions)` | `benchmarks/manifest.json` |

## 1.1.0

| Shipped | Records |
|---|---|
| A test run in its own process that writes to STDERR errors, with that text as the message, as under the incumbent — the output was dropped, silently. A `--parallel` worker's STDERR reaches the console as it would in process; fixture `12-separate-process` holds it against the real runner | D-124 |
| The folded Vitest suite has a name (`vitest` by default): `--testsuite` and `--exclude-testsuite` select it, a PHP-only selection such as `--filter` leaves it out with a line saying so, and a named suite takes `--filter` through as `--testNamePattern`. `--list-suites` lists it | D-125 |
| The console no longer prints OK over a failed run-scoped check | D-126 |
| Crucible's PHPStan extension is declared to `phpstan/extension-installer`, which loads it with no include line; `crucible phpstan-init` knows, and names a manual include that would now load it twice | D-127 |
| The PHPStan extension is held against phpstan-phpunit and pest-plugin-phpstan by probe 30 (a recorded table, re-proved against the live incumbents): `expect()` is generic and type matchers narrow the chain, `assertArrayHasKey`, `assertObjectHasProperty` and `assertContainsOnlyInstancesOf` narrow, and `check()`/`property()`/`table()` are declared by `phpstan/crucible-dialect.neon` instead of for every project | D-128 |
| `expect($x)->toBeString();` narrows `$x` itself, negated forms too; dataset rows, `#[TestWith]`, `#[TestWithJson]`, `#[Check]` claims and `table()` rows are checked against the parameters they feed | D-129 |
| Type tests: `assertType()` calls and `// crucible-type-error <identifier>` lines in `*.types.php` files are tests in the run, a folded suite named `types` | D-130 |
| `toMatchShape()` and `assertMatchesShape()`: a PHPStan type string checked at run time and narrowed for the analyser, agreeing with PHPStan's reading on 81 values | D-131 |
| `Gen::of('<type>')` draws values of a type string; `Gen::shape()`; minimum lengths for strings and lists | D-132 |
| Pest files get their class's `setUpBeforeClass()`/`tearDownAfterClass()` in Pest's order; discovery no longer stalls with the real PHPUnit installed; a dataset that throws fails its own test instead of the run | D-133 |
| Declared equivalent mutants (`@crucible-equivalent <reason>`, regions, lines), counted and listed, out of the score; `ShapeMutator` drops a returned array's keys one at a time | D-134 |
| The command-line snapshot harness (`composer conformance:cli`); a configuration that throws is reported, not a fatal | D-135 |
| PHPDoc checked at run time: measured with TypePHP 0.10.9, nothing built | D-136 |
| One PHPStan run and one narrowing path: lint-inline reports errors PHPStan places in no file; each Pest type matcher narrows as its assertion does, and `assertIsList()` reads as `toBeList()`; type tests read PHPStan's whole assertion family and error on a file that asserts nothing; `uses()` and `pest()->in()` read group and comma-list imports as PHP does; a spread `each` leaves the value to the items in both the chain and the variable; `Gen::of()` refuses a non-empty type no array can fill | D-137 |
| spatie/laravel-data's 1,338 tests in 61.08 s against 1.0.1's 328.52 s, median of three alternated runs: 5.4× faster, most of it discovery | `benchmarks/manifest.json` |
| The reports people read carry the logo — HTML coverage, testdox, PDF — and a sample of Crucible's own suite is on the site, in every format that records no local path (`.github/scripts/reports.php`, cruciblephp.com/reports) | D-137 |

## 1.1.1

| Shipped | Records |
|---|---|
| A child process's discarded descriptor opens the platform's null device — `NUL` on Windows — so PHPStan (type tests, `lint-inline`), `flakes`, `compat-check`, Vitest and the watch loop start there | `Runner\Process\NullDevice` |

## 1.1.2

| Shipped | Records |
|---|---|
| A cold mutation worker requires the mutant in place of a source file that inline discovery loads by path, so a class with `#[Check]` rows or doctests is judged by its tests | `Mutation\MutationAutoloader::replacing()` |
| `crucible mutate` sets its process up as a run does before discovery — compatibility aliases, bootstrap, ini, env, constants — so a Laravel suite loads and the warm forks see the configuration's env | `Runner\ProcessSetup` |
| PHPUnit's configuration is set for a real-PHPUnit `uses()` class under 13.4, which passes the event emitter to its CLI builder and `Registry::init()`, as under 13.3 | `Dialect\Pest\RealPhpUnitBootstrap` |

## 1.1.3

| Shipped | Records |
|---|---|
| `expectExceptionObject()` sets the class, message and code of one exception as three expectations, as under PHPUnit | `Framework\TestCase` |
| `expectNotToPerformAssertions()` is read by the runner through `Assert`'s per-test state, in both dialects, and reset before each test | `Assert\Assert::declareNoAssertions()` |
| `composer dump-autoload --strict-psr` passes on a checkout: every test class sits under the autoload rule, the nested-vendor fixtures are excluded from the classmap | `composer.json` |

## 1.1.4

| Shipped | Records |
|---|---|
| `--reproducible` reports are byte-identical across runs, sequential or parallel: no durations, no slowest tests, the tree ordered by path with nothing folded, the JSON duration and SARIF end time omitted rather than zeroed (D-138) | `Reporting\GenericReportWriter`, `Reporting\Document\Blocks\FoldingTree::$timed` |
| Migration mode sets the real PHPUnit's configuration, so a Laravel suite runs, and `compat-check` compares it, while `phpunit/phpunit` is still installed (D-139) | `Compat\PhpUnitCompatibility::load()` |
| `php artisan test` passes `--report`, every `--log-*` option and `--reproducible` through to the engine | `Bridge\Laravel\TestCommand` |
| The Laravel oracle's tests skip, named, when Composer's platform check refuses the running PHP, instead of failing in the oracle's autoloader | `tests/unit/Bridge/Laravel/LaravelOracle.php` |

## 1.1.5

| Shipped | Records |
|---|---|
| pcov coverage collects in `all` mode, so pcov 1.0.12 no longer dies by SIGSEGV in a filterless `inclusive` collect, on any PHP (D-140) | `Coverage\PcovDriver` |
| A worker killed by a signal says so in its tests' reason, naming the coverage driver it loaded (D-140) | `Runner\Process\WorkerProcess::signal()`, `Runner\Process\Supervisor` |
| `mutate` runs a mutant on a line no driver reports (attribute argument, property default, inner array line) against its method's or class's tests; an executable line nobody ran stays not covered (D-141) | `Mutation\CoveringTests`, `Coverage\TestLineMap::$executable` |
| A resumed `mutate` re-judges a mutant when a source or test-directory file its tests ran changed, fixtures included, never for vendor (D-142) | `CLI\Commands\MutationCommand::judgedBy()`, `Coverage\TestLineMap::$loaded` |
| Impact selection reads a trait used with an adaptation block and a PHP 8.3 typed constant's class type | `Impact\ReferenceScanner` |
| A stock Laravel 13 + Pest 4 project, plugin included, runs and compares with no change: the prelude defines Crucible's vocabulary first, `test()` with no arguments is the running test, an abstract base is made concrete, `expect()` takes no argument (D-145) | `Dialect/Pest/vocabulary-prelude.php`, `Dialect\Pest\RunningTest`, `Dialect\Pest\TraitComposer` |
| `toThrow()` takes a closure or an exception, and its negation is the exact inverse; the interface reading Pest gets wrong is restored by `Quirk::ThrowInterfaceAsMessage` (D-143) | `Dialect\Pest\Expectation::toThrow()`, `Configuration\Quirk` |
| `compat-check` prints Crucible's own error when it ran nothing and each drifted test's message (D-146) | `Compat\Migration\CrucibleRun::run()`, `CLI\Commands\CompatCheckCommand` |
| PHPStan types a property a `beforeEach` sets for the file's tests, `mixed` otherwise, never an undefined property (D-144) | `PHPStan\PestThisPropertyExtension`, `PHPStan\PestHookPropertyRule` |

## 1.1.6

| Shipped | Records |
|---|---|
| A constraint's additional failure description starts a line of its own, as PHPUnit writes it (D-147) | `Assert\Constraint\Constraint::evaluate()` |
| Every file a run is asked to write gets its missing directory where PHPUnit's does, and Crucible's own reports too; `--log-otr` and the text event logs refuse, as PHPUnit's do (D-148) | `Filesystem\OutputFile`, `Reporting\Subscriber\FileBackedSubscriber` |
| A report whose directory cannot be created is a configuration error before the run; one that cannot be opened afterwards is named after the summary, never a fatal (D-148) | `Reporting\GenericReportWriter::unwritten()` |
| A coverage file says "written to" only when it was written (D-148) | `CLI\PostRunReport::writeCoverage()` |
| An unmet exception expectation fails in PHPUnit's sentences: exported values, the expected code named, and where a wrong exception was thrown (D-149) | `Framework\TestCase::verifyThrowableMatchesExpectation()` |

## 1.1.7

| Shipped | Records |
|---|---|
| A `beforeEach`/`afterEach` inside `describe()` belongs to that block and its nested blocks, in declaration order with the file's; `beforeAll`/`afterAll` inside `describe()` is refused with Pest's message (D-150) | `Dialect\Pest\BlockHook`, `Dialect\Pest\PestRegistry`, `Dialect\Pest\PestBuilder::hooksOf()` |
| A global `afterEach` runs before the file's own, as Pest's does (D-150) | `Dialect\Pest\PestBuilder::effectiveState()` |
| `->in()` in `Pest.php` takes an absolute path, `__DIR__` included (D-150) | `Dialect\Pest\PestScopes::matching()` |

## 1.1.8

| Shipped | Records |
|---|---|
| A configured env value keeps what the environment defines unless forced, and never writes `$_SERVER`, as PHPUnit's `<env>`; workers start from the exported environment (D-151) | `Runner\ProcessSetup::applyEnv()`, `Configuration\Builder::env()`, `Runner\Process\WorkerProcess` |
| Test files and directories as arguments run instead of the configured suites, in workers too; a missing one stops the run with exit 2 (D-152) | `CLI\CliOptions::$paths`, `Runner\TestDiscoverer::discover()`, `Runner\Process\WorkerManifest` |
| The console's last line is the verdict, in PHPUnit's words and precedence; no passed tree when nothing passed (D-153) | `Reporting\ConsoleReporter::verdict()` |
| The issue kinds a run fails on are listed before the tally with the tests that triggered them; the progress line marks `W`, `D`, `N` (D-154) | `Reporting\ConsoleReporter::issueSection()`, `CLI\Commands\RunTestsCommand::listedIssueKinds()` |
| PHPUnit's output expectations, `beStrictAboutOutputDuringTests()`, and unexpected output printed and reported (D-155) | `Framework\TestCase::expectOutputString()`, `Runner\TestRunner`, `Configuration\Builder` |
| `output()` served through `__call()`, so a test class may keep an `output()` of its own (D-159) | `Framework\TestCase::__call()` |
| `No tests found` names the classes left out by the compatibility aliases being off; `migrate-config` turns them on with PHPUnit installed (D-156) | `CLI\Commands\RunTestsCommand::incumbentTestClasses()`, `Configuration\XmlMigrator` |
| PHPStan's result cache follows `Pest.php`, per file; `->in(__DIR__)` resolves in the analysis; PHPStan 2.3 is the declared minimum (D-157) | `PHPStan\DialectThisResolver::forScope()`, `PHPStan\UsesResolver` |
| `toBeList()` and `assertIsList()` narrow as PHPStan with phpstan-src#6800, on every supported version (D-158) | `PHPStan\ExpectationNarrowing::listOf()` |

## 1.2.0

| Shipped | Records |
|---|---|
| `mutate` runs a `match` arm's mutant against the tests of its whole `match`, prints each escape once with the lines it changed, lists errored, timed-out and not-covered mutants, and leaves the journal holding the last finished run (D-160) | `Mutation\CoveringTests`, `Mutation\MutantDiff`, `Mutation\MutationJournal::keepOnly()`, `CLI\Commands\MutationCommand` |
| The cache is a documented format: `manifest.json`, hashed version 2 coverage maps, and the stale-coverage warning by hash (D-161) | `Coverage\CacheManifest`, `Coverage\SourceHashes`, spec/cache-formats.md |
| A failing mock reads as PHPUnit's: count windows, the call shortened as PHPUnit writes it, a rejected `with()` failing at the call, omitted arguments compared as their defaults (D-162) | `Double\PhpUnitInvocation`, `Double\MethodConfigurator`, `Double\DoubleState::rejectMismatch()` |
| `--observe-types`: the phpdocs a run proves wrong fail it, and `observed-types.json` records what each function received and returned (D-163) | `Types\Observed\ObservedRun`, `Types\Observed\Observer`, `Types\Observed\ObservedTypesCheck` |
| Data sets numbered, tests listed and the testdox file written as PHPUnit does (D-164) | `Dialect\PhpUnit\TestBuilder`, `CLI\Commands\RunTestsCommand::printListing()`, `Reporting\TestDoxDocument::text()` |
| A failing assertion reads as its dialect's incumbent: PHPUnit's sentences and value export, Pest's negations and matcher failures (D-165) | `Assert\PhpUnitExporter`, `Assert\Constraint\Constraint::ownFailure()`, `Assert\Constraint\LogicalOr`, `Dialect\Pest\Expectation` |
| `createStub()` makes a stub with no `expects()` or `with()`, and a mock refuses a second `with()` per method (D-166) | `Double\TestDoubles::stub()`, `Double\DoubleState` |
| A `#[\SensitiveParameter]` value stays out of `table()` case names and property counterexamples (D-167) | `Assert\SensitiveArguments` |
| Coverage floored as PHPUnit prints it, missed lines as runs, `--coverage-target` (D-168) | `Coverage\CoveragePercent`, `Coverage\CoverageData::narrowedTo()`, `Coverage\TextReport` |

## 1.3.0

| Shipped | Records |
|---|---|
| A problem names the file and line worth opening: an assertion names the test file's line, an error the line it was thrown at, in the console, TestDox, Markdown and PDF reports | `Reporting\FailureLocation`, `Reporting\Document\ProblemEntry`, `Reporting\ConsoleReporter` |
| Named coverage targets, in `crucible.php` or as `--coverage-target Name=path`, each judged on its own slice | `Coverage\CoverageTarget`, `Coverage\CoverageTargetSet`, `Configuration\Builder::coverageTarget()` |
| `--coverage-min` (alias `--mins`): `Name:pct`, `Name1,Name2:pct` or `@file`, with the target's own floor winning over the option and `--min` | `Coverage\CoverageTargetSet`, `CLI\PostRunReport::coverageTargetFloors()` |

## 1.3.2

Thanks to Thomas (lekoala), whose Symfony 8.1 / Doctrine / PostgreSQL migration and issue #2 report
gave this release its real-world case, and whose pull requests addressed several of its items. The
two item-6 requests (`--testsuite` path intersection and per-class `--profile`) remain open.

| Shipped | Records |
|---|---|
| `env()`, `ini()` and constants apply before the bootstrap, as PHPUnit's do, so a bootstrap that boots an application reads the configured environment (D-169) | `Runner\ProcessSetup::phpSettings()` |
| Pre-run CLI output goes through the terminal stream, so it no longer marks HTTP headers as sent (D-170) | `Console\Output\CliOutput`, `CLI\Application`, `CLI\Commands\RunTestsCommand` |
| `LogicalAnd`, and `LogicalAnd` and `LogicalOr` under PHPUnit's names, for Symfony's BrowserKit and DomCrawler assertions (D-171) | `Assert\Constraint\LogicalAnd`, `Compat\PhpUnitCompatibility` |
| `->aroundEachTest()` and the around-test extension role: a per-test bracket in the process that runs the test, for rolled-back transactions (D-172) | `Extension\AroundEachTest`, `Configuration\Builder::aroundEachTest()`, `Runner\TestRunner` |
| A worker reads the run history only for `defects` and `duration` ordering (D-173) | `Configuration\ExecutionOrder::needsHistory()` |
| A coverage worker loads its driver by the bare name every platform resolves (D-174) | `Runner\Process\Supervisor::phpArguments()`, `Coverage\DriverFactory` |
| A test that leaves an error handler behind, or removes one it did not install, is risky, and the next test starts from the stack the previous one was given (D-176) | `Runner\IssueCollector`, `Runner\TestRunner` |
| `stubs/phpunit.php`: the aliased PHPUnit names declared for analysers that run no PHP, generated from the alias map (D-177) | `Compat\Stubs\PhpUnitDeclarations` |
| `@phpstan-assert` and `@psalm-assert` on `Assert`, derived from the extension's narrowing table (D-178) | `Assert\Assert`, `PHPStan\AssertConditions` |
| The dependency index keys on the Composer resolution and persists on Windows; a changed file names what it shadows (D-179) | `Impact\ImpactFingerprint`, `Impact\DependencyIndex`, `Impact\DependencyGraph::shadowedBy()` |
| A worker discovers its own units after loading what the parent's discovery loaded (D-180) | `Runner\Process\UnitDependencies`, `Runner\TestDiscoverer::discoverUnits()` |
| `--dirty` and `--test-suffix` narrow the plan and leave stored test data alone; renames and nested-directory runs reach the change set; a Pest `*Test.php` is selected when its `Pest.php` changes; a Vitest suite runs whole when its lockfile or configuration changes; every worker result is accounted for | `CLI\Commands\RunTestsCommand`, `Impact\ChangedFiles`, `Impact\ImpactSelection`, `Impact\VitestImpact`, `Runner\Process\Supervisor` |

## Design inputs honored

cargo-nextest (supervisor/worker, event-stream IPC, retries, partitioning) · TAP 14 /
test2json / Node reporter protocol (kernel) · Graham 1969 LPT (scheduling) · Bell & Kaiser
VMVM (isolation) · Ekstazi ISSTA 2015 (impact selection) · Vitest (watch, anti-haste-map
lazy graphs) · atoum (watch loop mode) · Luo FSE 2014 / iDFlakies / DeFlaker (flakiness) ·
Hypothesis (property testing) · Pest v4 docs (dialect spec, clean-room) · ParaTest token
contract (Laravel parallel).
