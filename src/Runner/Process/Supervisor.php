<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Runner\Process;

use LucianoPereira\Crucible\Attributes\PreserveGlobalState;
use LucianoPereira\Crucible\Attributes\RunClassInSeparateProcess;
use LucianoPereira\Crucible\Attributes\RunInSeparateProcess;
use LucianoPereira\Crucible\Attributes\RunTestsInSeparateProcesses;
use LucianoPereira\Crucible\Configuration\ExecutionOrder;
use LucianoPereira\Crucible\Configuration\Overrides;
use LucianoPereira\Crucible\Event\Emitter;
use LucianoPereira\Crucible\Event\Failure;
use LucianoPereira\Crucible\Event\IssueKind;
use LucianoPereira\Crucible\Event\Outcome;
use LucianoPereira\Crucible\Event\RunFinished;
use LucianoPereira\Crucible\Event\RunStarted;
use LucianoPereira\Crucible\Event\RunSummary;
use LucianoPereira\Crucible\Event\TestFinished;
use LucianoPereira\Crucible\Event\TestStarted;
use LucianoPereira\Crucible\Filesystem\WorkingDirectory;
use LucianoPereira\Crucible\Isolation\GlobalStateExport;
use LucianoPereira\Crucible\Runner\ResultCache;
use LucianoPereira\Crucible\Runner\StopOn;
use LucianoPereira\Crucible\Runner\TestRunner;
use LucianoPereira\Crucible\Runner\TimingOverhead;
use LucianoPereira\Crucible\Test\TestDefinition;
use LucianoPereira\Crucible\Test\TestGroup;
use LucianoPereira\Crucible\Test\TestId;

use function array_key_first;
use function array_map;
use function array_shift;
use function array_sum;
use function array_values;
use function bin2hex;
use function count;
use function extension_loaded;
use function file_get_contents;
use function fwrite;
use function hrtime;
use function in_array;
use function is_array;
use function is_file;
use function is_resource;
use function json_decode;
use function max;
use function random_bytes;
use function range;
use function spl_object_id;
use function sprintf;
use function str_contains;
use function stream_select;
use function sys_get_temp_dir;
use function trim;
use function unlink;
use function usleep;
use function usort;

use const PHP_EOL;
use const STDERR;

/**
 * The supervisor of the worker pool (nextest architecture): plans
 * which tests run in-process and which run in spawned workers, feeds
 * workers manifests, multiplexes their NDJSON streams, and re-emits
 * every test-scoped event onto the one supervisor-owned stream —
 * listeners (console, NDJSON log, result cache) cannot tell where a
 * test ran.
 *
 * Workers are consumed from a queue in LPT order (Graham 1969):
 * costliest unit first, next unit to the first free slot — cached
 * durations make the estimate. A worker that reaches EOF without its
 * run:finish handshake crashed: every expected-but-unfinished test is
 * reported as errored, with the worker's stderr tail as the reason.
 * The crash is contained; the run continues.
 */
final class Supervisor
{
    private const float SELECT_TIMEOUT_SECONDS = 0.05;

    /** @var array<string, int> */
    private array $counts = [
        'pass' => 0, 'fail' => 0, 'error' => 0, 'skip' => 0, 'incomplete' => 0, 'risky' => 0, 'untested' => 0,
    ];

    /** @var array<string, int> */
    private array $issueCounts = ['deprecations' => 0, 'notices' => 0, 'warnings' => 0];

    /**
     * Whether every unit accounted for exactly the results it was given
     * (D-071). A missing result reported as a synthetic error fills the
     * tally, but the omission still means the run did not visit
     * everything its plan named — so `complete` stays absent.
     */
    private bool $accounted = true;

    /**
     * Workers that were expected to leave a coverage artifact and did
     * not. The merge is by glob, so a missing file is otherwise just
     * less data — and less data can pass a floor.
     */
    private int $missingCoverageArtifacts = 0;

    /**
     * @param non-empty-string  $crucibleBinary
     * @param non-empty-string  $configurationPath
     * @param ?int<0, max>      $retries           the run's resolved retry budget (G4), carried into every manifest
     * @param ?non-empty-string $browserOverride   CLI --browser engine, carried into every manifest (D-064)
     * @param Overrides         $overrides         configuration values the CLI overrode, carried into every manifest
     * @param list<non-empty-string> $includePaths the spec's --include-path, carried into every manifest
     * @param bool              $fullSuite         no CLI selection narrowed the plan (D-071); with every planned test finished, run:finish reports complete
     * @param bool              $processIsolation  the spec's --process-isolation: every test gets its own worker, as if it carried #[RunInSeparateProcess]
     * @param DependencyValues  $dependencyValues  shared with the in-process runner, so a prerequisite that ran here reaches a dependent that runs in a worker
     * @param list<non-empty-string> $paths        the run's test paths (D-152), carried into every manifest so a worker discovers what the parent did
     * @param bool              $noExtensions     CLI --no-extensions, carried into every manifest (D-172) so a worker registers no configured extension either — the around-test role included
     * @param StopOn            $stopOn            the resolved stop-on policy: carried into every worker and used to halt dispatch
     * @param int               $watchdogSeconds   a unit that reports nothing for this long is terminated; 0 = no watchdog
     * @param bool                   $fullDiscovery every worker repeats the parent's whole discovery (D-180); the default, because only a parent that watched its own discovery can say a worker need not
     * @param ?list<non-empty-string> $onlySuites
     * @param list<non-empty-string>  $exceptSuites
     * @param list<non-empty-string>  $suffixes
     * @param list<non-empty-string>  $preload       what each worker requires before discovering its own units (D-180)
     * @param ?resource               $diagnostics   where the supervisor's own warnings and the workers' stray stderr go; STDERR when null
     */
    public function __construct(
        private readonly Emitter $emitter,
        private readonly TestRunner $inProcessRunner,
        private readonly ResultCache $history,
        private readonly EventParser $parser,
        private readonly string $crucibleBinary,
        private readonly string $configurationPath,
        private readonly WorkingDirectory $workingDirectory,
        private readonly ExecutionOrder $order = ExecutionOrder::Declared,
        private readonly int $seed = 0,
        private readonly int $parallel = 1,
        private readonly int $watchdogSeconds = 600,
        private readonly ?int $retries = null,
        private readonly ?string $coverageDirectory = null,
        private readonly bool $updateSnapshots = false,
        private readonly bool $coverageBranch = false,
        private readonly bool $pathCoverage = false,
        private readonly ?bool $strictCoverage = null,
        private readonly ?string $browserOverride = null,
        private readonly bool $debugOverride = false,
        private readonly bool $fullSuite = false,
        private readonly Overrides $overrides = new Overrides(),
        private readonly array $includePaths = [],
        private readonly bool $processIsolation = false,
        private readonly DependencyValues $dependencyValues = new DependencyValues(),
        private readonly array $paths = [],
        private readonly bool $noExtensions = false,
        private readonly StopOn $stopOn = new StopOn(),
        private readonly bool $fullDiscovery = true,
        private readonly ?array $onlySuites = null,
        private readonly array $exceptSuites = [],
        private readonly array $suffixes = [],
        private readonly array $preload = [],
        private readonly mixed $diagnostics = null,
    ) {}

    /**
     * The stream for the supervisor's own warnings: STDERR in a run, a
     * buffer a test reads in a test that drives a supervisor in process,
     * where STDERR would be the test run's own output.
     *
     * @return resource
     */
    private function diagnostics(): mixed
    {
        return is_resource($this->diagnostics) ? $this->diagnostics : STDERR;
    }

    /**
     * Workers do not inherit the parent's -d flags, so whichever
     * driver the parent is running with is re-created on the child
     * command line (D-041) — by its bare name, the one form every
     * platform resolves against its own extension_dir: `pcov.so`
     * exists nowhere on Windows, and `php -d extension=pcov.so`
     * answers "Unable to load dynamic library" while the bare `pcov`
     * finds php_pcov.dll. Measured with the same mechanism class the
     * drivers load through: `-d extension=mbstring` and `-d
     * zend_extension=opcache` both resolve here, their `.so` forms do
     * not. A driver the child's php.ini already loads produces a
     * harmless already-loaded notice.
     *
     * Without coverage the child gets the opposite instruction: an
     * xdebug hooking every call inflates every duration the worker
     * reports, and the durations feed the result cache the scheduler
     * plans from. Step debugging is left alone — a mode carrying
     * `debug` is an operator with a debugger attached, not a default.
     *
     * @return list<non-empty-string>
     */
    private function phpArguments(): array
    {
        if ($this->coverageDirectory === null) {
            return extension_loaded('xdebug') && !str_contains(TimingOverhead::mode(), 'debug')
                ? ['-d', 'xdebug.mode=off']
                : [];
        }

        // Branch analysis is xdebug territory (D-062) — a pcov child
        // could collect lines but never branches, so the supervisor
        // recreates the driver its own detection chose.
        if (extension_loaded('pcov') && !$this->coverageBranch) {
            return ['-d', 'extension=pcov', '-d', 'pcov.enabled=1'];
        }

        if (extension_loaded('xdebug')) {
            return ['-d', 'zend_extension=xdebug', '-d', 'xdebug.mode=coverage'];
        }

        return [];
    }

    /**
     * @param list<TestGroup>  $groups     already scheduled
     * @param ?callable(): ?RunSummary $afterTests run-scoped work emitted inside the run (checks, and the Vitest fold-in returning its count delta)
     *                                      bracket — after the workers, before RunFinished
     * @param ?callable(): bool $beforeTests the static checks, after run:start and before any worker (D-204);
     *                                       true stops the run there, as the sequential runner does
     */
    public function run(array $groups, ?callable $afterTests = null, ?callable $beforeTests = null): RunSummary
    {
        $started = hrtime(true);

        $planned = 0;

        foreach ($groups as $group) {
            $planned += count($group->tests);
        }

        // Same plan size the sequential runner announces: a reader
        // showing progress against a total must not lose it because the
        // run happened to be parallel.
        $this->emitter->emit(new RunStarted(tests: $planned));

        if ($beforeTests !== null && $beforeTests()) {
            $this->emitter->emit(new RunFinished(new RunSummary(), (hrtime(true) - $started) / 1e9, false));

            return new RunSummary();
        }

        [$inProcess, $units] = $this->plan($groups);

        // #[Depends] across the process boundary: a unit that needs a
        // value some other unit produces makes that producer record it.
        // Asked for before anything runs, so the in-process portion —
        // which goes first — keeps what the workers will need.
        $needed = [];

        foreach ($units as $unit) {
            foreach ($unit->dependsOn as $name) {
                if (!in_array($name, $needed, true)) {
                    $needed[] = $name;
                }
            }
        }

        $this->dependencyValues->want($needed);

        $units = array_map(
            static function (PlannedUnit $planned) use ($needed): PlannedUnit {
                $provides = [];

                foreach ($planned->expected as $id) {
                    if (in_array($id->name, $needed, true) && !in_array($id->name, $provides, true)) {
                        $provides[] = $id->name;
                    }
                }

                return $planned->providing($provides);
            },
            $units,
        );

        if ($inProcess !== []) {
            $this->tallySummary($this->inProcessRunner->execute($inProcess));
        }

        $this->runUnits($units);

        $delta = $afterTests !== null ? $afterTests() : null;

        $summary = new RunSummary(
            passed: $this->counts['pass'],
            failed: $this->counts['fail'],
            errored: $this->counts['error'],
            skipped: $this->counts['skip'],
            incomplete: $this->counts['incomplete'],
            risky: $this->counts['risky'],
            deprecations: $this->issueCounts['deprecations'],
            notices: $this->issueCounts['notices'],
            warnings: $this->issueCounts['warnings'],
            untested: $this->counts['untested'],
        );

        // Same D-071 completeness rule as the sequential runner: lost
        // workers report their tests as errored, so the tally only falls
        // short of the plan when something halted the run. Computed on
        // the PHP plan before external results (Vitest) fold in.
        $complete = $this->fullSuite && $this->accounted && $summary->total() === $planned;

        if ($delta instanceof RunSummary) {
            $summary = $summary->plus($delta);
        }

        $this->emitter->emit(new RunFinished(
            $summary,
            (hrtime(true) - $started) / 1e9,
            $complete,
        ));

        return $summary;
    }

    /**
     * Splits the scheduled groups into the in-process remainder and
     * the worker units, honoring the spec's three isolation levels:
     * #[RunClassInSeparateProcess] sends the whole group to one
     * worker; #[RunTestsInSeparateProcesses] (class) and
     * #[RunInSeparateProcess] (method) send each marked test to its
     * own worker. --process-isolation is the run-wide form of the
     * last one: every test is marked. With --parallel above 1 there
     * is no in-process remainder: every group becomes a unit.
     *
     * @param list<TestGroup> $groups
     *
     * @return array{list<TestGroup>, list<PlannedUnit>}
     */
    private function plan(array $groups): array
    {
        $inProcess = [];
        $units     = [];

        foreach ($groups as $group) {
            if ($group->tests === []) {
                continue;
            }

            $file = $group->tests[0]->id->file;

            $wholeClass = false;

            foreach ($group->tests as $test) {
                if ($test->metadata->has(RunClassInSeparateProcess::class)) {
                    $wholeClass = true;

                    break;
                }
            }

            if ($wholeClass) {
                $units[] = $this->unitFor($file, $group->tests, isolated: true);

                continue;
            }

            $remaining     = [];
            $isolatedNames = [];

            foreach ($group->tests as $test) {
                $isolated = $this->processIsolation
                    || $test->metadata->has(RunInSeparateProcess::class)
                    || $test->metadata->has(RunTestsInSeparateProcesses::class);

                if (!$isolated) {
                    $remaining[] = $test;

                    continue;
                }

                // Dataset rows share a declared name and one worker.
                if (!in_array($test->id->name, $isolatedNames, true)) {
                    $isolatedNames[] = $test->id->name;
                }
            }

            foreach ($isolatedNames as $name) {
                $rows = [];

                foreach ($group->tests as $test) {
                    if ($test->id->name === $name) {
                        $rows[] = $test;
                    }
                }

                $units[] = $this->unitFor($file, $rows, isolated: true);
            }

            if ($remaining === []) {
                continue;
            }

            if ($this->parallel > 1) {
                $units[] = $this->unitFor($file, $remaining);

                continue;
            }

            $inProcess[] = count($remaining) === count($group->tests)
                ? $group
                : new TestGroup($group->name, $remaining, $group->beforeAll, $group->afterAll);
        }

        return [$inProcess, $units];
    }

    /**
     * Units always carry exact id strings, never "the whole file" —
     * whatever selection (--filter, --group) removed on the
     * supervisor side must stay removed on the worker side.
     *
     * @param non-empty-string     $file
     * @param list<TestDefinition> $tests
     * @param bool                 $isolated the tests asked for their own process (see {@see attributeStderr()})
     */
    private function unitFor(string $file, array $tests, bool $isolated = false): PlannedUnit
    {
        $cost     = 0.0;
        $ids      = [];
        $expected = [];
        $own      = [];

        foreach ($tests as $test) {
            $expected[] = $test->id;
            $ids[]      = $test->id->toString();
            $own[]      = $test->id->name;
            $cost += $this->history->duration($test->id->toString()) ?? 0.0;
        }

        // A prerequisite this unit runs itself resolves in-process; only
        // what it cannot produce has to arrive from an earlier unit.
        $dependsOn = [];

        foreach ($tests as $test) {
            foreach ($test->dependencies as $dependency) {
                if (!in_array($dependency, $own, true) && !in_array($dependency, $dependsOn, true)) {
                    $dependsOn[] = $dependency;
                }
            }
        }

        // Method-before-class precedence is already settled in the
        // collection, so the first match is the effective one.
        $preserve = false;

        foreach ($tests as $test) {
            if ($test->metadata->first(PreserveGlobalState::class)?->enabled === true) {
                $preserve = true;

                break;
            }
        }

        return new PlannedUnit(new WorkUnit($file, $ids, $cost), $expected, $dependsOn, [], $preserve, $isolated);
    }

    /**
     * @param list<PlannedUnit> $units
     */
    private function runUnits(array $units): void
    {
        // LPT: costliest unit first, next unit to the first free slot.
        // The sort is stable, so unknown costs keep scheduled order.
        usort($units, static fn(PlannedUnit $a, PlannedUnit $b): int => $b->unit->estimatedCost <=> $a->unit->estimatedCost);

        /** @var array<int, WorkerProcess> $active */
        $active = [];

        /** @var array<int, array<string, int>> $finished finished test occurrences per worker */
        $finished = [];

        /** @var array<int, array<string, int>> $expectedCounts the unit's id occurrences per worker */
        $expectedCounts = [];

        /** @var array<int, ?int> $plannedCounts what each worker says it discovered */
        $plannedCounts = [];

        /** @var array<int, ?int> $reportedTotals what each worker says it finished */
        $reportedTotals = [];

        $slots = max($this->parallel, 1);

        // ParaTest's parallel contract: each worker slot carries a
        // stable TEST_TOKEN (1..N, reused as slots free up, so
        // token-keyed databases and caches are reused, not
        // multiplied) plus a run-unique UNIQUE_TEST_TOKEN. Only a
        // parallel run sets them.
        /** @var list<int<1, max>> $freeSlots */
        $freeSlots = range(1, $slots);

        /** @var array<int, int<1, max>> $slotOf worker object id => slot */
        $slotOf = [];

        $runToken = bin2hex(random_bytes(8));

        // What earlier units (and the in-process portion) produced.
        $available = $this->dependencyValues->provided();

        $exported = null;

        // A result matching the stop-on policy ends dispatch: units
        // already running finish, but no new slot starts a unit after
        // the test that asked the run to stop.
        $halted = false;

        /** @var array<int, ?non-empty-string> $artifactOf worker object id => where it writes its values */
        $artifactOf = [];

        /** @var array<int, ?non-empty-string> $coverageArtifactOf worker object id => where it writes coverage */
        $coverageArtifactOf = [];

        /** @var array<int, bool> $isolatedOf worker object id => its unit asked for its own process */
        $isolatedOf = [];

        /** @var array<int, int> $lastActivity worker object id => hrtime(true) of its last event frame */
        $lastActivity = [];

        /** @var array<int, array<string, int>> $startedCounts worker object id => started occurrences per id */
        $startedCounts = [];

        /** @var array<int, true> $timedOut worker object id => the watchdog terminated it */
        $timedOut = [];

        while ((!$halted && $units !== []) || $active !== []) {
            while (!$halted && $units !== [] && count($active) < $slots) {
                // A unit whose prerequisites have not been produced yet
                // waits for them, so long as something is still running
                // that might produce them. When nothing is active the
                // head goes anyway: an unsatisfiable dependency must
                // report untested, not stall the run.
                $index = $this->nextReady($units, $available, $active === []);

                if ($index === null) {
                    break;
                }

                $planned = $units[$index];
                unset($units[$index]);
                $units = array_values($units);
                $slot  = array_shift($freeSlots) ?? 1;

                $artifact = $planned->provides === []
                    ? null
                    : sys_get_temp_dir() . '/crucible-depends-' . bin2hex(random_bytes(6)) . '.json';

                $incoming = [];

                foreach ($planned->dependsOn as $name) {
                    if (isset($available[$name])) {
                        $incoming[$name] = $available[$name];
                    }
                }

                // #[PreserveGlobalState(true)]: captured at dispatch, so
                // the worker sees the state as it stands now rather than
                // as it stood when the run was planned. Captured once —
                // every later unit that asks gets the same snapshot,
                // which is also what makes the skip warnings print once.
                $globalState = null;

                if ($planned->preserveGlobalState) {
                    if (!$exported instanceof GlobalStateExport) {
                        $exported = GlobalStateExport::capture();

                        // On stderr: stdout is the progress view's, and a
                        // note about the run is not a test event — it has
                        // no place in the NDJSON contract.
                        foreach ($exported->skipped as $name) {
                            fwrite($this->diagnostics(), sprintf(
                                'Global state was not preserved for %s: no serializer can carry it.' . PHP_EOL,
                                $name,
                            ));
                        }
                    }

                    $globalState = $exported->toJson();
                }

                $coverageArtifact = $this->coverageDirectory !== null
                    ? $this->coverageDirectory . '/worker-' . bin2hex(random_bytes(6)) . '.json'
                    : null;

                $worker = WorkerProcess::spawn(
                    $this->crucibleBinary,
                    $this->workingDirectory,
                    new WorkerManifest(
                        $this->configurationPath,
                        [$planned->unit],
                        $this->order,
                        $this->seed,
                        $this->parallel > 1 ? $slot : null,
                        $this->parallel > 1 ? $runToken . '_' . $slot : null,
                        $this->retries,
                        $this->stopOn,
                        $coverageArtifact,
                        $this->updateSnapshots,
                        $this->coverageBranch,
                        $this->strictCoverage,
                        $this->browserOverride,
                        $this->debugOverride,
                        $this->overrides,
                        $this->includePaths,
                        $incoming,
                        $planned->provides,
                        $artifact,
                        $this->pathCoverage,
                        $globalState,
                        $this->paths,
                        $this->noExtensions,
                        $this->fullDiscovery,
                        $this->onlySuites,
                        $this->exceptSuites,
                        $this->suffixes,
                        $this->preload,
                    ),
                    $planned->expected,
                    $this->phpArguments(),
                );

                /** @var array<string, int> $wanted */
                $wanted = [];

                foreach ($planned->expected as $expected) {
                    $id          = $expected->toString();
                    $wanted[$id] = ($wanted[$id] ?? 0) + 1;
                }

                if (!$worker instanceof WorkerProcess) {
                    $freeSlots[]     = $slot;
                    $this->accounted = false;
                    $this->reportMissing($wanted, [], 'The worker process for this test could not be started.');

                    continue;
                }

                $key = spl_object_id($worker);

                $active[$key]             = $worker;
                $finished[$key]           = [];
                $expectedCounts[$key]     = $wanted;
                $plannedCounts[$key]      = null;
                $reportedTotals[$key]     = null;
                $slotOf[$key]             = $slot;
                $artifactOf[$key]         = $artifact;
                $coverageArtifactOf[$key] = $coverageArtifact;
                $isolatedOf[$key]         = $planned->isolated;
                $lastActivity[$key]       = hrtime(true);
                $startedCounts[$key]      = [];
            }

            if ($active === []) {
                continue;
            }

            $this->await($active);

            foreach ($active as $key => $worker) {
                // stdout carries only user output: discarding it
                // keeps the pipe from filling, and its readiness is what
                // wakes the loop. Events travel on stderr, behind the
                // marker nextLine() splits on.
                $worker->drainStdout();

                while (($line = $worker->nextLine()) !== null) {
                    $lastActivity[$key] = hrtime(true);

                    if ($this->parser->isRunFinished($line)) {
                        $worker->markFinished();
                        $reportedTotals[$key] = $this->parser->reportedTotal($line);

                        continue;
                    }

                    $plannedTotal = $this->parser->plannedTotal($line);

                    if ($plannedTotal !== null) {
                        $plannedCounts[$key] = $plannedTotal;

                        continue;
                    }

                    $event = $this->parser->parse($line);

                    if (!$event instanceof \LucianoPereira\Crucible\Event\Event) {
                        continue;
                    }

                    // What the worker wrote before a test started (a
                    // startup notice, the bootstrap) belongs to no test;
                    // what it wrote while one ran belongs to that test.
                    if ($event instanceof TestStarted) {
                        $id     = $event->test->toString();
                        $seen   = $startedCounts[$key][$id] ?? 0;
                        $wanted = $expectedCounts[$key][$id] ?? 0;

                        // A start for an id this unit never planned must
                        // not reach the one true stream: a later
                        // reportMissing() would then start the same id a
                        // second time. It is the start-side of the
                        // unplanned-result rule (D-022).
                        if ($wanted === 0 || $seen >= $wanted) {
                            $this->accounted = false;

                            fwrite($this->diagnostics(), sprintf(
                                'Worker started %s, which its unit did not expect; ignored.' . PHP_EOL,
                                $id,
                            ));

                            $this->forwardStderr($worker->takeStderr());

                            continue;
                        }

                        $startedCounts[$key][$id] = $seen + 1;

                        $this->forwardStderr($worker->takeStderr());
                    }

                    if ($event instanceof TestFinished && $isolatedOf[$key]) {
                        $event = $this->attributeStderr($event, $worker->takeStderr());
                    } elseif ($event instanceof TestFinished) {
                        $this->forwardStderr($worker->takeStderr());
                    }

                    if ($event instanceof TestFinished) {
                        $id     = $event->test->toString();
                        $seen   = $finished[$key][$id] ?? 0;
                        $wanted = $expectedCounts[$key][$id] ?? 0;

                        // A result the unit did not ask for — a provider
                        // row the parent and worker disagree on, a
                        // duplicated event, or a repetition the plan
                        // never contained — must not reach the totals
                        // or the stream: it would make the run look more
                        // finished than its plan, and its id would fail
                        // to match the plan's accounting either way.
                        if ($seen >= $wanted) {
                            $this->accounted = false;

                            fwrite($this->diagnostics(), sprintf(
                                'Worker reported a result for %s that its unit did not expect; ignored.' . PHP_EOL,
                                $id,
                            ));

                            continue;
                        }

                        $finished[$key][$id] = $seen + 1;
                    }

                    $this->emitter->emit($event);

                    if ($event instanceof TestFinished) {
                        $this->tally($event->outcome);

                        if ($event->blocked) {
                            $this->counts['untested']++;
                        }

                        $this->tallyIssues($event);

                        $kinds = array_map(
                            static fn($issue): IssueKind => $issue->kind,
                            $event->issues,
                        );

                        if ($this->stopOn->matches($event->outcome, $kinds)) {
                            $halted = true;
                        }
                    }
                }

                if (!$worker->atEof()) {
                    continue;
                }

                $missing = $this->missing($expectedCounts[$key], $finished[$key]);
                $keepLog = !$worker->hasFinished() || $missing !== [];

                $worker->close(keepLog: $keepLog);

                // A crash carries the tail in its reason already; a clean
                // exit hands over whatever came after the last test.
                if ($worker->hasFinished()) {
                    $this->forwardStderr($worker->takeStderr());
                }

                $logNote = $keepLog && $worker->stderrLogPath() !== null
                    ? ' Worker log: ' . $worker->stderrLogPath()
                    : '';

                if (!$worker->hasFinished()) {
                    $this->accounted = false;

                    $reason = isset($timedOut[$key])
                        ? sprintf(
                            'The worker made no progress for %d seconds and was terminated by the watchdog.',
                            $this->watchdogSeconds,
                        ) . ($worker->stderrTail() !== '' ? ' Worker stderr: ' . $worker->stderrTail() : '') . $logNote
                        : 'The worker process running this test exited unexpectedly.'
                            . $this->signalNote($worker->signal())
                            . ($worker->stderrTail() !== '' ? ' Worker stderr: ' . $worker->stderrTail() : '')
                            . $logNote;

                    $this->reportMissing($expectedCounts[$key], $finished[$key], $reason);
                } elseif ($missing !== []) {
                    // The handshake said the worker finished. Either it
                    // ran fewer tests than the plan named (rediscovery
                    // dropped them), its stdout lost terminal events, or
                    // a stop-on halted it after the last result it
                    // emitted. Only the last is acknowledged, and only
                    // when the worker's own account matches what arrived
                    // AND it had planned the whole unit.
                    $acknowledgedStop = $this->stopOn->any()
                        && $reportedTotals[$key] !== null
                        && $reportedTotals[$key] === array_sum($finished[$key])
                        && $plannedCounts[$key] === array_sum($expectedCounts[$key]);

                    if (!$acknowledgedStop) {
                        $this->accounted = false;

                        $this->reportMissing(
                            $expectedCounts[$key],
                            $finished[$key],
                            'The worker finished without reporting this test.'
                                . ($worker->stderrTail() !== '' ? ' Worker stderr: ' . $worker->stderrTail() : '')
                                . $logNote,
                        );
                    }
                }

                $coverageArtifact = $coverageArtifactOf[$key] ?? null;

                if ($coverageArtifact !== null && !is_file($coverageArtifact)) {
                    $this->accounted = false;
                    $this->missingCoverageArtifacts++;

                    fwrite($this->diagnostics(), sprintf(
                        'Coverage: the worker for %s wrote no artifact to %s; the coverage floor cannot be judged against the whole run.' . PHP_EOL,
                        $expectedCounts[$key] === [] ? 'its unit' : array_key_first($expectedCounts[$key]),
                        $coverageArtifact,
                    ));
                }

                $freeSlots[] = $slotOf[$key];

                // Whatever this unit was asked to produce is now
                // available to the units that were waiting for it.
                $artifact = $artifactOf[$key] ?? null;

                if ($artifact !== null) {
                    $available = [...$available, ...$this->readValues($artifact)];
                }

                unset(
                    $active[$key],
                    $finished[$key],
                    $expectedCounts[$key],
                    $plannedCounts[$key],
                    $reportedTotals[$key],
                    $slotOf[$key],
                    $artifactOf[$key],
                    $coverageArtifactOf[$key],
                    $isolatedOf[$key],
                    $lastActivity[$key],
                    $startedCounts[$key],
                    $timedOut[$key],
                );
            }

            // Check only after the readable work has been processed: a
            // frame sitting in the pipe is activity, and terminating
            // before reading it would kill a healthy worker at the
            // deadline boundary.
            if ($this->watchdogSeconds > 0) {
                $now = hrtime(true);

                foreach ($active as $key => $worker) {
                    if (isset($timedOut[$key]) || $now - $lastActivity[$key] < $this->watchdogSeconds * 1_000_000_000) {
                        continue;
                    }

                    $timedOut[$key] = true;
                    $worker->terminate();
                }
            }
        }
    }

    /**
     * A test that asked for its own process and wrote to STDERR there (D-124)
     * errors, with that text as the message — PHPUnit's rule for a
     * child process (ChildProcessResultProcessor), so a suite moving
     * across keeps its verdicts. The output is never dropped: dropping
     * it hid a debugging probe with nothing saying it was lost.
     */
    private function attributeStderr(TestFinished $event, string $stderr): TestFinished
    {
        $text = trim($stderr);

        if ($text === '') {
            return $event;
        }

        $message = 'The test wrote to STDERR in its separate process:' . PHP_EOL . $text;

        if ($event->failure instanceof Failure) {
            $message .= PHP_EOL . PHP_EOL . 'The test itself also reported: ' . $event->failure->message;
        }

        return new TestFinished(
            $event->test,
            Outcome::Errored,
            $event->duration,
            new Failure($message),
            $event->attempt,
            null,
            $event->issues,
            $event->quarantined,
            $event->property,
            $event->retried,
            $event->snapshots,
            $event->propertyClean,
            $event->snapshotKeys,
            false,
            $event->assertions,
        );
    }

    /**
     * Output that belongs to no isolated test reaches the console as it
     * would have in process: on STDERR, verbatim. A --parallel worker is
     * only a share of the run, so its tests keep the in-process rule.
     */
    private function forwardStderr(string $stderr): void
    {
        if ($stderr !== '') {
            fwrite($this->diagnostics(), $stderr);
        }
    }

    /**
     * The first unit whose prerequisites are all available, or — when
     * nothing is running that could still satisfy one — the first unit
     * regardless, so an unproducible dependency ends as a reported
     * untested rather than a stalled run.
     *
     * @param list<PlannedUnit>     $units
     * @param array<string, string> $available
     */
    private function nextReady(array $units, array $available, bool $nothingActive): ?int
    {
        foreach ($units as $index => $planned) {
            $ready = true;

            foreach ($planned->dependsOn as $name) {
                if (!isset($available[$name])) {
                    $ready = false;

                    break;
                }
            }

            if ($ready) {
                return $index;
            }
        }

        return $nothingActive && $units !== [] ? 0 : null;
    }

    /**
     * @return array<string, string>
     */
    private function readValues(string $artifact): array
    {
        if (!is_file($artifact)) {
            return [];
        }

        $decoded = json_decode((string) file_get_contents($artifact), true);
        @unlink($artifact);

        return is_array($decoded) ? DependencyValues::fromArray($decoded) : [];
    }

    /**
     * Blocks until any active worker has data (or the timeout passes).
     *
     * @param array<int, WorkerProcess> $active
     */
    private function await(array $active): void
    {
        $read        = [];
        $fileChannel = false;

        foreach ($active as $worker) {
            $stdout = $worker->stdout();

            if (is_resource($stdout)) {
                $read[] = $stdout;
            }

            if (!$worker->stderrIsSelectable()) {
                $fileChannel = true;

                continue;
            }

            $stderr = $worker->stderr();

            if (is_resource($stderr)) {
                $read[] = $stderr;
            }
        }

        $write  = null;
        $except = null;

        if ($read !== []) {
            @stream_select($read, $write, $except, 0, $fileChannel ? 0 : (int) (self::SELECT_TIMEOUT_SECONDS * 1_000_000));
        }

        if ($fileChannel) {
            usleep(1_000);
        }
    }

    /**
     * The id occurrences a unit was given but never reported, as a set.
     *
     * @param array<string, int> $expected
     * @param array<string, int> $finished
     *
     * @return array<string, int>
     */
    private function missing(array $expected, array $finished): array
    {
        $missing = [];

        foreach ($expected as $id => $wanted) {
            $shortfall = $wanted - ($finished[$id] ?? 0);

            if ($shortfall > 0) {
                $missing[$id] = $shortfall;
            }
        }

        return $missing;
    }

    /**
     * Every expected occurrence the worker never finished is errored —
     * visibly, on the stream, with the worker diagnostics. A lost
     * worker, a dropped event, or a result the worker never produced
     * must never mean silently lost tests.
     *
     * @param array<string, int> $expected
     * @param array<string, int> $finished
     * @param non-empty-string   $reason
     */
    private function reportMissing(array $expected, array $finished, string $reason): void
    {
        foreach ($expected as $id => $wanted) {
            $seen = $finished[$id] ?? 0;

            for ($occurrence = $seen; $occurrence < $wanted; $occurrence++) {
                $test = TestId::fromString($id);

                if (!$test instanceof TestId) {
                    continue;
                }

                $this->emitter->emit(new TestStarted($test));
                $this->emitter->emit(new TestFinished($test, Outcome::Errored, 0.0, reason: $reason));
                $this->tally(Outcome::Errored);
            }
        }
    }

    /**
     * A worker killed by a signal says so, and under coverage names the
     * driver it carried: a crashing driver leaves no stderr of its own.
     */
    private function signalNote(?int $signal): string
    {
        if ($signal === null) {
            return '';
        }

        $note = ' It was killed by signal ' . $signal;

        if ($this->coverageDirectory !== null) {
            $note .= extension_loaded('pcov') && !$this->coverageBranch
                ? ', with the pcov coverage driver loaded'
                : ', with the xdebug coverage driver loaded';
        }

        return $note . '.';
    }

    /**
     * How many dispatched units left no coverage artifact. The caller
     * turns a non-zero count into a failed run, because a partial merge
     * must never be judged as the whole suite.
     */
    public function missingCoverageArtifacts(): int
    {
        return $this->missingCoverageArtifacts;
    }

    private function tally(Outcome $outcome): void
    {
        $this->counts[$outcome->value]++;
    }

    private function tallyIssues(TestFinished $event): void
    {
        foreach ($event->issues as $issue) {
            $this->issueCounts[match ($issue->kind) {
                IssueKind::Deprecation => 'deprecations',
                IssueKind::Notice      => 'notices',
                IssueKind::Warning     => 'warnings',
            }]++;
        }
    }

    private function tallySummary(RunSummary $summary): void
    {
        $this->counts['pass'] += $summary->passed;
        $this->counts['fail'] += $summary->failed;
        $this->counts['error'] += $summary->errored;
        $this->counts['skip'] += $summary->skipped;
        $this->counts['incomplete'] += $summary->incomplete;
        $this->counts['risky'] += $summary->risky;
        $this->counts['untested'] += $summary->untested;
        $this->issueCounts['deprecations'] += $summary->deprecations;
        $this->issueCounts['notices'] += $summary->notices;
        $this->issueCounts['warnings'] += $summary->warnings;
    }
}
