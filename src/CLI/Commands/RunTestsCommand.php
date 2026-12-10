<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\CLI\Commands;

use Closure;
use LucianoPereira\Crucible\Architecture\Architecture;
use LucianoPereira\Crucible\Attributes\Group;
use LucianoPereira\Crucible\Attributes\Large;
use LucianoPereira\Crucible\Attributes\Medium;
use LucianoPereira\Crucible\Attributes\RunClassInSeparateProcess;
use LucianoPereira\Crucible\Attributes\RunInSeparateProcess;
use LucianoPereira\Crucible\Attributes\RunTestsInSeparateProcesses;
use LucianoPereira\Crucible\Attributes\Small;
use LucianoPereira\Crucible\Attributes\Todo;
use LucianoPereira\Crucible\Attributes\TodoStatus;
use LucianoPereira\Crucible\Browser\BrowserConfiguration;
use LucianoPereira\Crucible\Browser\BrowserEngine;
use LucianoPereira\Crucible\Browser\Browsing;
use LucianoPereira\Crucible\CLI\CliOptions;
use LucianoPereira\Crucible\CLI\PhpConfigurationCheck;
use LucianoPereira\Crucible\CLI\PostRunReport;
use LucianoPereira\Crucible\Clock\Clock;
use LucianoPereira\Crucible\Clock\SourceDateEpoch;
use LucianoPereira\Crucible\Clock\SystemClock;
use LucianoPereira\Crucible\Compat\DeclaredNamesFile;
use LucianoPereira\Crucible\Compat\ForeignNames;
use LucianoPereira\Crucible\Compat\PhpUnitCompatibility;
use LucianoPereira\Crucible\Configuration\Configuration;
use LucianoPereira\Crucible\Configuration\Crucible;
use LucianoPereira\Crucible\Configuration\ExecutionOrder;
use LucianoPereira\Crucible\Configuration\LoadedConfiguration;
use LucianoPereira\Crucible\Configuration\Loader;
use LucianoPereira\Crucible\Configuration\Overrides;
use LucianoPereira\Crucible\Configuration\TestSuite;
use LucianoPereira\Crucible\Console\Components\Splash;
use LucianoPereira\Crucible\Console\Output\CliOutput;
use LucianoPereira\Crucible\Console\Runtime\Runtime;
use LucianoPereira\Crucible\Console\Style\Style as ConsoleStyle;
use LucianoPereira\Crucible\Console\Terminal\Capabilities;
use LucianoPereira\Crucible\Coverage\CacheManifest;
use LucianoPereira\Crucible\Coverage\CoverageCollector;
use LucianoPereira\Crucible\Coverage\CoverageMap;
use LucianoPereira\Crucible\Coverage\CoverageTargetSet;
use LucianoPereira\Crucible\Coverage\DriverFactory;
use LucianoPereira\Crucible\Dialect\Pest\Expectation;
use LucianoPereira\Crucible\Dialect\Pest\PestFileSniffer;
use LucianoPereira\Crucible\Dialect\Pest\PestScopes;
use LucianoPereira\Crucible\Event\Emitter;
use LucianoPereira\Crucible\Event\EventTextWriter;
use LucianoPereira\Crucible\Event\IssueKind;
use LucianoPereira\Crucible\Event\NdjsonWriter;
use LucianoPereira\Crucible\Event\Outcome;
use LucianoPereira\Crucible\Event\RunSummary;
use LucianoPereira\Crucible\Exceptions\Exception;
use LucianoPereira\Crucible\Extension\AroundEachTest;
use LucianoPereira\Crucible\Extension\Check;
use LucianoPereira\Crucible\Extension\CheckRunner;
use LucianoPereira\Crucible\Extension\Extension;
use LucianoPereira\Crucible\Extension\ReadsTestOutput;
use LucianoPereira\Crucible\Extension\TestOutput;
use LucianoPereira\Crucible\Filesystem\AtomicFile;
use LucianoPereira\Crucible\Filesystem\OutputFile;
use LucianoPereira\Crucible\Filesystem\WorkingDirectory;
use LucianoPereira\Crucible\Impact\ChangedFiles;
use LucianoPereira\Crucible\Impact\DependencyGraph;
use LucianoPereira\Crucible\Impact\DependencyIndex;
use LucianoPereira\Crucible\Impact\ImpactFingerprint;
use LucianoPereira\Crucible\Impact\ImpactSelection;
use LucianoPereira\Crucible\Impact\VitestImpact;
use LucianoPereira\Crucible\Isolation\GlobalStateExport;
use LucianoPereira\Crucible\Mutation\MutationAutoloader;
use LucianoPereira\Crucible\Reporting\GenericReportWriter;
use LucianoPereira\Crucible\Reporting\MapView;
use LucianoPereira\Crucible\Reporting\ProfileReporter;
use LucianoPereira\Crucible\Reporting\ProgressView\ProgressViewRegistry;
use LucianoPereira\Crucible\Reporting\ReportFormat\ReportFormatRegistry;
use LucianoPereira\Crucible\Reporting\Style;
use LucianoPereira\Crucible\Reporting\Subscriber\SubscriberRegistry;
use LucianoPereira\Crucible\Runner\CheckLog;
use LucianoPereira\Crucible\Runner\DeprecationBaseline;
use LucianoPereira\Crucible\Runner\FlakinessLog;
use LucianoPereira\Crucible\Runner\IssueLog;
use LucianoPereira\Crucible\Runner\NameFilter;
use LucianoPereira\Crucible\Runner\OutcomeLog;
use LucianoPereira\Crucible\Runner\Process\DependencyValues;
use LucianoPereira\Crucible\Runner\Process\EventParser;
use LucianoPereira\Crucible\Runner\Process\Supervisor;
use LucianoPereira\Crucible\Runner\Process\UnitDependencies;
use LucianoPereira\Crucible\Runner\Process\WorkerManifest;
use LucianoPereira\Crucible\Runner\Process\WorkerProcess;
use LucianoPereira\Crucible\Runner\ProcessSetup;
use LucianoPereira\Crucible\Runner\PropertyFailures;
use LucianoPereira\Crucible\Runner\PropertyFailureWriter;
use LucianoPereira\Crucible\Runner\Repetition;
use LucianoPereira\Crucible\Runner\ResultCache;
use LucianoPereira\Crucible\Runner\ResultCacheWriter;
use LucianoPereira\Crucible\Runner\RunnerOptions;
use LucianoPereira\Crucible\Runner\Scheduler;
use LucianoPereira\Crucible\Runner\Shard;
use LucianoPereira\Crucible\Runner\TestDiscoverer;
use LucianoPereira\Crucible\Runner\TestLocation;
use LucianoPereira\Crucible\Runner\TestRecordLog;
use LucianoPereira\Crucible\Runner\TestRunner;
use LucianoPereira\Crucible\Runner\TestSelection;
use LucianoPereira\Crucible\Snapshot\InlineSnapshotWriter;
use LucianoPereira\Crucible\Snapshot\SnapshotLog;
use LucianoPereira\Crucible\Snapshot\SnapshotPruner;
use LucianoPereira\Crucible\Test\TestGroup;
use LucianoPereira\Crucible\Types\Observed\ObservedRun;
use LucianoPereira\Crucible\Types\Observed\ObservedTypesCheck;
use LucianoPereira\Crucible\Types\TypeTestRunner;
use LucianoPereira\Crucible\Types\TypeTestSuite;
use LucianoPereira\Crucible\Version;
use LucianoPereira\Crucible\Vitest\VitestRunner;
use LucianoPereira\Crucible\Vitest\VitestSuite;
use ReflectionClass;

use function array_column;
use function array_filter;
use function array_keys;
use function array_map;
use function array_pad;
use function array_unique;
use function array_values;
use function basename;
use function class_exists;
use function count;
use function ctype_digit;
use function explode;
use function file;
use function file_put_contents;
use function fopen;
use function fwrite;
use function get_declared_classes;
use function get_included_files;
use function getcwd;
use function glob;
use function htmlspecialchars;
use function implode;
use function in_array;
use function is_dir;
use function is_file;
use function is_string;
use function is_subclass_of;
use function json_encode;
use function ksort;
use function max;
use function mkdir;
use function ob_end_clean;
use function ob_start;
use function printf;
use function random_int;
use function realpath;
use function rtrim;
use function sort;
use function sprintf;
use function str_contains;
use function str_ends_with;
use function str_starts_with;
use function stream_get_contents;
use function stream_isatty;
use function strlen;
use function substr;
use function trim;
use function unlink;

use const DIRECTORY_SEPARATOR;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;
use const PHP_EOL;
use const STDERR;
use const STDIN;
use const STDOUT;

/**
 * `crucible` with no subcommand: run the configured test suite. Owns
 * both the parent-process orchestration (`execute()`) and the child
 * worker protocol (`worker()`) — the two ends of the same process
 * split that process isolation and parallelism use throughout a run.
 */
final class RunTestsCommand
{
    /** Milliseconds per sweep frame while the suite is discovered. */
    private const int DISCOVERY_FRAME_MS = 70;

    /**
     * @param list<string>     $argv
     */
    public function execute(CliOptions $options, array $argv, WorkingDirectory $workingDirectory): int
    {
        $postRun       = new PostRunReport($this->clockFor($options));
        $eventStreamTo = $options->logEventsJson;

        // What the configuration and bootstrap load is part of the run's
        // environment: a helper they require defines what discovery and
        // the tests see, so editing it must widen impact selection just
        // like editing the configuration itself. Captured as a delta
        // around each require, never as "every loaded file", because
        // Crucible's own classes are loaded here too.
        $includedBeforeConfiguration = get_included_files();
        $environmentIncludes         = [];

        try {
            // --no-configuration runs against no crucible.php at all: no
            // configured suites, so a path given on the command line runs
            // on its own, and with no path there is nothing to discover.
            $loaded = $options->noConfiguration
                ? new LoadedConfiguration(Crucible::configure()->build(), '(none)')
                : (new Loader())->load($workingDirectory, $options->configuration);
        } catch (Exception $e) {
            CliOutput::line($e->getMessage());

            // Missing or broken alike, the run cannot proceed: PHPUnit
            // exits 2 for both.
            return 2;
        }

        $configuration = $loaded->configuration;

        $environmentIncludes = $this->projectIncludes(
            $includedBeforeConfiguration,
            get_included_files(),
            $workingDirectory->path,
        );

        $coverageTargets = CoverageTargetSet::resolve(
            $configuration->coverageTargets,
            $options->coverageTargets,
            $options->coverageTargetFloors,
            $workingDirectory,
        );

        if (is_string($coverageTargets)) {
            CliOutput::line($coverageTargets);

            return 1;
        }

        try {
            $note = $this->applyCompatibilityPolicy($configuration);
        } catch (Exception $e) {
            CliOutput::line($e->getMessage());

            return 1;
        }

        if ($note !== null) {
            CliOutput::line($note . PHP_EOL);
        }

        // The php.ini advisory, opt-in: a machine misconfigured for
        // development is worth saying once, before the run, and is
        // never a verdict about the code.
        if ($options->warnWhenPhpIsNotConfiguredForDevelopment === true) {
            foreach (PhpConfigurationCheck::warnings() as $warning) {
                CliOutput::line($warning);
            }
        }

        $overrides = $this->overrides($options, $workingDirectory);

        // A bootstrap that is not there is a run that cannot proceed.
        // Skipped instead, the tests ran without the autoloader or the
        // application it would have booted, and a suite that happened not
        // to need it passed.
        $bootstrap = $overrides->bootstrap ?? $configuration->bootstrap;

        if ($bootstrap !== null && !is_file($workingDirectory->absolute($bootstrap))) {
            CliOutput::line(sprintf('Bootstrap "%s" does not exist.', $workingDirectory->absolute($bootstrap)));

            return 2;
        }

        $includedBeforeBootstrap = get_included_files();

        $this->applyPhpSettings($configuration, $workingDirectory, $overrides, $options->includePaths);

        $environmentIncludes = array_values(array_unique([
            ...$environmentIncludes,
            ...$this->projectIncludes(
                $includedBeforeBootstrap,
                get_included_files(),
                $workingDirectory->path,
            ),
        ]));

        // Observed in this process alone: a worker's calls never reach it.
        if ($options->observeTypes) {
            if (($options->parallel ?? 1) > 1) {
                CliOutput::line('--observe-types watches the calls of this process, so it cannot run with --parallel.');

                return 2;
            }

            ObservedRun::start($configuration->source, $workingDirectory);
        }

        $emitter = new Emitter($this->clockFor($options));

        // The issue log feeds the threshold policy and the baseline
        // update; as a listener it sees worker results too.
        $issueLog = new IssueLog();
        $emitter->subscribe($issueLog);

        // Which tests ended skipped, incomplete, or errored, and why: the
        // tally counts them, the --display-* family names them.
        $outcomeLog = new OutcomeLog();
        $emitter->subscribe($outcomeLog);

        // How each test ended and how long it took, for the XML
        // coverage index's <tests>: coverage says which test touched a
        // line, not how that test finished.
        $testRecords = new TestRecordLog();
        $emitter->subscribe($testRecords);

        // Run-scoped checks (command gates) collected off the stream —
        // like IssueLog, so they are seen wherever they are emitted.
        $checkLog = new CheckLog();
        $emitter->subscribe($checkLog);

        // The G4 tallies: flaky passes and quarantined failures, for
        // the exit-code policy and the post-run notes.
        $flakiness = new FlakinessLog();
        $emitter->subscribe($flakiness);

        // What an --update-snapshots run recorded (D-066) — the
        // counts ride test:finish, so workers tally identically.
        $snapshotLog = new SnapshotLog();
        $emitter->subscribe($snapshotLog);

        // The JSON stream is Crucible's own and gets its directory, as every
        // report does; the text forms are PHPUnit's, which refuses (D-148).
        if ($eventStreamTo !== null) {
            $stream = OutputFile::prepareDirectory($eventStreamTo) ? fopen($eventStreamTo, 'w') : false;

            if ($stream === false) {
                CliOutput::line(sprintf('Cannot open %s for the event stream.', $eventStreamTo));

                return 1;
            }

            $emitter->subscribe(new NdjsonWriter($stream));
        }

        // The same stream rendered for a person rather than a parser:
        // one line per event, the verbose form keeping the payload.
        // --no-logging has already cleared both (see CliOptions).
        foreach ([[$options->logEventsText, false], [$options->logEventsVerboseText, true]] as [$textLogTo, $verbose]) {
            if ($textLogTo === null) {
                continue;
            }

            $stream = fopen($textLogTo, 'w');

            if ($stream === false) {
                CliOutput::line(sprintf('Cannot open %s for the event stream.', $textLogTo));

                return 1;
            }

            $emitter->subscribe(new EventTextWriter($stream, $verbose, $options->withTelemetry));
        }

        // Subscriber plugins (junit built in, any third party's own
        // subscriber registered the same way in crucible.php) —
        // --log-junit= is convenience sugar for the same underlying
        // "key:path" selection --subscriber= takes, so there's exactly
        // one dispatch mechanism under both spellings. A subscriber's
        // params reach its own constructor (not a call-time argument
        // like a report format's), so resolve() here both validates
        // and constructs, and the result subscribes straight to the
        // emitter — no wrapper listener, unlike GenericReportWriter.
        $selectedSubscribers = [];

        foreach ($options->subscriber as $entry) {
            [$key, $path] = array_pad(explode(':', $entry, 2), 2, null);

            if ($key === null || $path === null || $key === '' || $path === '') {
                CliOutput::line(sprintf('Malformed --subscriber value "%s": expected "key:path".', $entry));

                return 1;
            }

            $selectedSubscribers[$key] = $path;
        }

        if ($options->logJunit !== null) {
            $selectedSubscribers['junit'] = $options->logJunit;
        }

        // The documentation view's file targets take the same path: one
        // dispatch mechanism under every spelling.
        foreach ([
            'otr'             => $options->logOtr,
            'testdox-text'    => $options->testdoxText,
            'testdox-html'    => $options->testdoxHtml,
            'testdox-summary' => $options->testdoxSummary,
        ] as $key => $path) {
            if ($path !== null) {
                $selectedSubscribers[$key] = $path;
            }
        }

        if ($selectedSubscribers !== []) {
            $subscribers = $configuration->subscribers;

            foreach ($selectedSubscribers as $key => $path) {
                if (!isset($subscribers[$key])) {
                    CliOutput::line(sprintf('Subscriber "%s" is not registered — add it via ->subscriber() in crucible.php.', $key));

                    return 1;
                }

                $subscribers[$key]['params']['output'] = $path;
            }

            $subscriberRegistry = new SubscriberRegistry($subscribers);

            try {
                foreach (array_keys($selectedSubscribers) as $key) {
                    $emitter->subscribe($subscriberRegistry->resolve($key));
                }
            } catch (Exception $e) {
                CliOutput::line($e->getMessage());

                return 1;
            }
        }

        // Report-format plugins (pdf/markdown built in, any third
        // party's own format registered the same way in crucible.php)
        // — --log-pdf=/--log-markdown= are convenience sugar for the
        // same underlying "key:path" selection --report= takes, so
        // there's exactly one dispatch mechanism under both spellings.
        $selections = [];

        foreach ($options->report as $entry) {
            [$key, $path] = array_pad(explode(':', $entry, 2), 2, null);

            if ($key === null || $path === null || $key === '' || $path === '') {
                CliOutput::line(sprintf('Malformed --report value "%s": expected "key:path".', $entry));

                return 1;
            }

            $selections[] = [$key, $path];
        }

        if ($options->logPdf !== null) {
            $selections[] = ['pdf', $options->logPdf];
        }

        if ($options->logMarkdown !== null) {
            $selections[] = ['markdown', $options->logMarkdown];
        }

        // A format renders once, to one path. Asked for at two, one would
        // be dropped without a word — refused instead, naming both.
        $selectedReportFormats = [];

        foreach ($selections as [$format, $output]) {
            $already = $selectedReportFormats[$format] ?? null;

            if ($already !== null && $already !== $output) {
                CliOutput::line(sprintf('Report format "%s" is asked for twice, at %s and at %s: one path per format.', $format, $already, $output));

                return 1;
            }

            $selectedReportFormats[$format] = $output;
        }

        $reportWriter = null;

        if ($selectedReportFormats !== []) {
            $reportFormats = $configuration->reportFormats;

            foreach ($selectedReportFormats as $key => $path) {
                if (!isset($reportFormats[$key])) {
                    CliOutput::line(sprintf('Report format "%s" is not registered — add it via ->reportFormat() in crucible.php.', $key));

                    return 1;
                }

                $reportFormats[$key]['params']['output'] = $path;
            }

            $registry = new ReportFormatRegistry($reportFormats);

            try {
                foreach (array_keys($selectedReportFormats) as $key) {
                    $registry->resolve($key);
                }
            } catch (Exception $e) {
                CliOutput::line($e->getMessage());

                return 1;
            }

            try {
                $reportWriter = new GenericReportWriter($registry, array_keys($selectedReportFormats), $configuration->reportTitle, $options->reproducible);
            } catch (Exception $e) {
                CliOutput::line($e->getMessage());

                return 1;
            }

            $emitter->subscribe($reportWriter);
        }

        $order = $configuration->executionOrder;

        if ($options->orderBy !== null) {
            $order = ExecutionOrder::tryFrom($options->orderBy);

            if (!$order instanceof ExecutionOrder) {
                CliOutput::line(sprintf('Unknown --order-by value "%s": use default, defects, duration, random, reverse or size.', $options->orderBy));

                return 2;
            }
        }

        $cacheDirectory = $options->cacheDirectory ?? $configuration->cacheDirectory;
        $cacheResult    = $options->cacheResult ?? $configuration->cacheResult;
        $cacheFile      = $workingDirectory->absolute($cacheDirectory) . '/results.json';
        $cache          = $cacheResult ? ResultCache::load($cacheFile) : new ResultCache();

        $propertyFile = $workingDirectory->absolute($cacheDirectory) . '/property-failures.json';

        if ($cacheResult) {
            $emitter->subscribe(new ResultCacheWriter($cache, $cacheFile));
            $emitter->subscribe(new PropertyFailureWriter($propertyFile));
        }

        $seed = 0;

        // Both history-aware orderings read the result cache, so asking
        // for one with recording off is asking for nothing to happen —
        // said out loud rather than silently ignored, as in the spec.
        if (!$cacheResult && $order->needsHistory()) {
            CliOutput::line(sprintf('Tests cannot be ordered by %s because recording of the test run history is disabled.' . PHP_EOL, $order->value));
        }

        if ($order === ExecutionOrder::Random) {
            $seed = $options->randomOrderSeed ?? random_int(0, 2147483647);

            CliOutput::line(sprintf('Random seed: %d' . PHP_EOL, $seed));
        }

        if ($options->testsuite !== null) {
            $known = [
                ...array_map(static fn($suite): string => $suite->name, $configuration->testSuites),
                ...array_map(static fn(VitestSuite $suite): string => $suite->name, $configuration->vitest),
                ...array_map(static fn(TypeTestSuite $suite): string => $suite->name, $configuration->typeTests),
            ];

            foreach ($options->testsuite as $requested) {
                if (!in_array($requested, $known, true)) {
                    CliOutput::line(sprintf('The requested test suite "%s" is not configured.', $requested));

                    return 1;
                }
            }
        }

        // A path with a line names the test at that line (D-201); everything
        // below sees the plain file, and the selection narrows to the line.
        [$paths, $locations] = TestLocation::split($options->paths, $workingDirectory);

        // ✓ PHPUnit 13.4.3: a path that is neither a file nor a directory
        // stops the run before anything runs, exit 2 (D-152).
        foreach ($paths as $path) {
            $absolute = $workingDirectory->absolute($path);

            if (!is_file($absolute) && !is_dir($absolute)) {
                CliOutput::line(sprintf('Test file "%s" not found', $path));

                return 2;
            }
        }

        // The longest silence in a run that has not started yet: every
        // test file is parsed before a single one executes. The grid
        // opens onto that silence rather than after it, so the frame is
        // already up, ticking, saying what it is waiting for — and the
        // cells appear in it rather than the whole thing arriving at
        // once over a line that said something else.
        $opened = $this->openGrid($options, $configuration, $workingDirectory->relative($loaded->path));

        $viewListsIssues = false;

        // A run that will spawn workers watches its own discovery, so each
        // worker can load what it loaded and discover only its units
        // (D-180). A sequential run has no worker to tell, and pays nothing.
        $workerDiscovery = UnitDependencies::full();
        $observe         = ($options->parallel ?? 1) > 1 || $options->processIsolation;

        $discover = static function () use ($configuration, $workingDirectory, $options, $paths, $observe, &$workerDiscovery): array {
            $discover = static fn(): array => (new TestDiscoverer())->discover(
                $configuration,
                $workingDirectory,
                $options->testsuite,
                $options->excludeTestsuite,
                $options->testSuffixes,
                $paths,
            );

            if (!$observe) {
                return $discover();
            }

            [$groups, $workerDiscovery] = UnitDependencies::observe($discover, $workingDirectory, $configuration->source);

            return $groups;
        };

        try {
            $groups = $opened instanceof MapView ? $discover() : $this->discoveryMark()->sweepWhile($discover);
        } catch (Exception $e) {
            CliOutput::line($e->getMessage());

            // 2, not 1: discovery failing means no suite was built, and
            // HELP.md's table reserves 2 for "the run could not proceed
            // — a configuration error". 1 says "failures, errors",
            // which claims tests ran and disagreed. A CI job acts on
            // those differently: fix the tests, or fix the setup.
            return 2;
        }

        // The progress view, chosen AFTER discovery so a Pest.php
        // pest()->printer()->compact() declaration is known (D-066);
        // nothing is emitted before the run itself. --view=<key> is
        // the general selection mechanism (any registered progress
        // view, third-party or built-in) and wins outright, being the
        // most explicit; absent that, the existing precedence holds:
        // the CLI flag still beats the suite file (D-023), and
        // testdox/teamcity/console remain mutually exclusive — exactly
        // one view is ever subscribed.
        $compact       = PestScopes::printerPreference() === 'compact';
        $testdoxWanted = $options->testdox ?? ($compact ? false : $configuration->testdox);

        // The default is the map wherever a screen can be redrawn, and the
        // dot-per-test view wherever one cannot — a pipe, a CI log, a dumb
        // terminal. {@see Capabilities::animation()} draws that line, and
        // {@see MapView::isDefaultFor()} is the same question the banner
        // asked earlier, so the two cannot disagree about what is coming.
        $selectedView = match (true) {
            $options->view !== null                      => $options->view,
            $testdoxWanted                               => 'testdox',
            $options->teamcity === true                  => 'teamcity',
            Capabilities::animation(Runtime::terminal()) => MapView::DEFAULT_KEY,
            default                                      => 'console',
        };

        $progressViews = $configuration->progressViews;
        $viewRegistry  = new ProgressViewRegistry($progressViews);

        if (!$viewRegistry->has($selectedView)) {
            CliOutput::line(sprintf('Progress view "%s" is not registered — add it via ->progressView() in crucible.php.', $selectedView));

            return 1;
        }

        // These are not user-configured params — they are engine-computed
        // from the command line the same run already resolves — so they are
        // injected here, mirroring how --log-junit's path is injected into
        // a subscriber's params. A view that does not declare one simply
        // does not receive it, which is how a third-party view stays free
        // of options it never agreed to.
        $computed = $this->viewParams($options, $configuration, $workingDirectory->relative($loaded->path));
        $declared = array_column($viewRegistry->describe($selectedView)->params, 'name');

        // The view lists the issues itself, before its verdict (D-154).
        $viewListsIssues = $opened instanceof MapView || in_array('issues', $declared, true);
        $injected        = [];

        foreach ($computed as $name => $value) {
            if ($value !== null && in_array($name, $declared, true)) {
                $injected[$name] = $value;
            }
        }

        // A view that names the configuration itself is not told it twice:
        // printed here, the line would be covered by the frame that opens
        // a moment later and left under the report as though it were part
        // of the run's output.
        // The JSON listing is read by a program: stdout is the document alone (D-201).
        if (!$options->noOutput && !in_array('configuration', $declared, true) && $options->list !== 'tests-json') {
            $aliased = $this->aliasedNames($configuration);

            CliOutput::line(sprintf('Configuration: %s', $loaded->path) . ($aliased === null ? '' : PHP_EOL . $aliased) . PHP_EOL);
        }

        if ($injected !== []) {
            $progressViews[$selectedView] = [
                'class'  => $progressViews[$selectedView]['class'],
                'params' => [...$progressViews[$selectedView]['params'], ...$injected],
            ];
            $viewRegistry = new ProgressViewRegistry($progressViews);
        }

        // --no-output means no output: the view is never subscribed, so
        // nothing writes a character. Everything else about the run —
        // the exit code, the log targets, the reports — is unchanged.
        if (!$options->noOutput) {
            try {
                // The grid may already be on screen, holding the frame
                // discovery ran on. Resolving a second one would open a
                // second surface over the first and leave it behind.
                $emitter->subscribe($opened ?? $viewRegistry->resolve($selectedView, $options->stderr ? STDERR : STDOUT));
            } catch (Exception $e) {
                CliOutput::line($e->getMessage());

                return 1;
            }
        }

        // --log-teamcity is the teamcity view sent to a file instead of the
        // terminal, resolved through the same registry entry --teamcity
        // uses. It does not replace the progress output, and --no-output
        // does not silence it: it is a log target, not output.
        if ($options->logTeamcity !== null) {
            $stream = OutputFile::prepareDirectory($options->logTeamcity) ? fopen($options->logTeamcity, 'w') : false;

            if ($stream === false) {
                CliOutput::line(sprintf('Cannot open %s for the TeamCity log.', $options->logTeamcity));

                return 1;
            }

            try {
                $emitter->subscribe($viewRegistry->resolve('teamcity', $stream));
            } catch (Exception $e) {
                CliOutput::line($e->getMessage());

                return 1;
            }
        }

        // Subscribed after the progress printer so its block lands below
        // the summary rather than interleaved with the dots.
        if ($options->profile) {
            $emitter->subscribe(new ProfileReporter(STDOUT, new Style($this->colorsEnabled($options, $configuration))));
        }

        // The Vitest suites this run folds in (D-079). Full by default;
        // narrowed to the change set under impact selection below, where
        // an affected JS suite also keeps the run alive when no PHP test
        // is (a changed .vue with no PHP dependents).
        $vitestSuites = $this->foldedSelection($options, $configuration->vitest, 'Vitest suite');
        $typeSuites   = $this->foldedSelection($options, $configuration->typeTests, 'Type-test suite');

        // A folded suite named with --testsuite takes the name filter too.
        if ($options->testsuite !== null && $options->filter !== null) {
            $filter       = $options->filter;
            $vitestSuites = array_map(static fn(VitestSuite $suite): VitestSuite => $suite->filtered($filter), $vitestSuites);
            $typeSuites   = array_map(static fn(TypeTestSuite $suite): TypeTestSuite => $suite->filtered($filter), $typeSuites);
        }
        $jsAffected = false;

        // Impact selection (G3): narrow to the tests whose dependency
        // closure intersects the change set. Runs before the name and
        // group filters, which then narrow further.
        if ($options->changed !== null || $options->related !== [] || $options->dirty) {
            // --dirty is --changed against HEAD: fromGit() already
            // reports staged, unstaged AND untracked files, which is
            // exactly what "uncommitted" means.
            $reference = $options->dirty && $options->changed === null ? 'HEAD' : $options->changed;

            $changed = $reference !== null
                ? ChangedFiles::fromGit($workingDirectory, $reference)
                : new ChangedFiles();

            if (is_string($changed)) {
                CliOutput::line(sprintf('Option %s: %s', $options->dirty && $options->changed === null ? '--dirty' : '--changed', $changed));

                return 1;
            }

            $files = $changed->files;

            foreach ($options->related as $related) {
                $absolute = realpath($workingDirectory->absolute($related));

                if ($absolute === false) {
                    CliOutput::line(sprintf('Option --related: %s does not exist.', $related));

                    return 1;
                }

                $files[] = $absolute;
            }

            // The paths as the run received them. ImpactSelection
            // resolves them against the project root at its own
            // boundary, together with the change set; resolving one
            // here and one there is how a relative --configuration
            // came to never match (D-036).
            /** @var list<non-empty-string> $environment */
            $environment = [$loaded->path, ...$environmentIncludes, ...$configuration->environmentFiles];

            $configuredBootstrap = $options->bootstrap ?? $configuration->bootstrap;

            if ($configuredBootstrap !== null && $configuredBootstrap !== '') {
                $environment[] = $configuredBootstrap;
            }

            // Coverage-observed edges (D-041), when a coverage run has
            // produced them: execution sees the dynamic dependencies
            // static analysis cannot.
            $observed = [];

            foreach (CoverageMap::load($workingDirectory->absolute($options->cacheDirectory ?? $configuration->cacheDirectory) . '/coverage-map.json') as $testFile => $sourceFiles) {
                $edges = [];

                foreach ($sourceFiles as $sourceFile) {
                    $absolute = realpath($workingDirectory->absolute($sourceFile));

                    if ($absolute !== false) {
                        $edges[] = $absolute;
                    }
                }

                $absoluteTest = realpath($workingDirectory->absolute($testFile));

                if ($absoluteTest !== false && $edges !== []) {
                    $observed[$absoluteTest] = $edges;
                }
            }

            // The Vitest suites answer for their own directories (D-080),
            // so the PHP tier must not report those changes as accounted
            // for by nothing — both tiers print, and they would disagree.
            $claimedPaths = [];

            foreach ($configuration->vitest as $suite) {
                $claimed = realpath(
                    WorkingDirectory::isAbsolute($suite->directory)
                        ? $suite->directory
                        : $workingDirectory->path . '/' . $suite->directory,
                );

                if ($claimed !== false) {
                    $claimedPaths[] = $claimed;
                }
            }

            // The graph memoizes only within one process, so without an
            // index every run re-reads and re-scans every source file to
            // find its references. The index replays a file whose bytes
            // have not changed, keyed on a fingerprint of everything
            // else the answer depends on - the composer manifests and
            // the loader resolution a class name goes through, and the
            // Pest.php/Datasets above a file, which change what it
            // depends on without touching it.
            //
            // The cache directory is the run's resolved one: a
            // --cache-directory run that kept writing the configured
            // directory would replay from an index it was never told to
            // warm, and CI setups that point the flag at a wiped
            // between-jobs path would silently keep the stale one.
            $graph = new DependencyGraph(
                $workingDirectory->path,
                observedEdges: $observed,
                index: new DependencyIndex(
                    $workingDirectory->absolute($options->cacheDirectory ?? $configuration->cacheDirectory),
                    ImpactFingerprint::of($workingDirectory->path, $groups),
                    $workingDirectory->path,
                ),
            );

            $impact = (new ImpactSelection(
                $graph,
                $workingDirectory->path,
                $environment,
                $configuration->impactRules,
                $claimedPaths,
                (new PestFileSniffer())->hasTopLevelCalls(...),
            ))->select($groups, new ChangedFiles($files, $changed->deleted));

            // Written after the selection, so a run that resolved
            // nothing new writes nothing.
            $graph->persist();

            foreach ($impact->notes as $impactNote) {
                CliOutput::line($impactNote);
            }

            // The JS tier of the same change set (D-080): narrow the
            // configured Vitest suites the way ImpactSelection narrowed
            // the PHP groups. An affected suite makes the run non-empty
            // even when no PHP test is.
            if ($vitestSuites !== []) {
                [$vitestSuites, $vitestNotes] = VitestImpact::select(
                    $vitestSuites,
                    new ChangedFiles($files, $changed->deleted),
                    $workingDirectory,
                );
                $jsAffected = $vitestSuites !== [];

                foreach ($vitestNotes as $vitestNote) {
                    CliOutput::line($vitestNote);
                }
            }

            // A type test can change with any PHP file or the analyser's
            // configuration (D-130); a change touching neither leaves the
            // type suites out rather than start an analysis for nothing.
            // Deletions count too: the defining file is already gone, so
            // checking only the remaining paths answered green for a run
            // whose type assertion had just gone red.
            if ($typeSuites !== [] && !$this->typesCanChange($files, $changed->deleted)) {
                $typeSuites = [];
            }

            CliOutput::line();

            if ($impact->groups !== null) {
                if ($impact->groups === [] && !$jsAffected && $typeSuites === []) {
                    CliOutput::line('No tests are affected by the given changes.');

                    return 0;
                }

                $groups = $impact->groups;
            }
        }

        // Count the work-in-progress tests --no-wip drops, from the
        // discovered set, so the exclusion is never silent.
        $wipExcluded = 0;

        if ($options->noWip) {
            foreach ($groups as $group) {
                foreach ($group->tests as $test) {
                    $marker = $test->metadata->first(Todo::class);

                    if ($marker instanceof Todo && $marker->status === TodoStatus::Wip) {
                        ++$wipExcluded;
                    }
                }
            }
        }

        $testIds = $this->idSelection($options, $workingDirectory);

        if (is_string($testIds)) {
            CliOutput::line($testIds);

            return 1;
        }

        $testFiles = $this->fileSelection($options, $workingDirectory);

        if (is_string($testFiles)) {
            CliOutput::line($testFiles);

            return 1;
        }

        $groups = (new TestSelection(
            $options->filter !== null ? new NameFilter($options->filter) : null,
            $options->groups,
            $options->excludeGroups,
            $options->todos,
            $options->assignee,
            $options->issue,
            $options->noWip,
            $options->excludeFilter !== null ? new NameFilter($options->excludeFilter) : null,
            $options->covers,
            $options->uses,
            $options->requiresPhpExtension,
            $testIds,
            $testFiles,
        ))->apply($groups);

        if ($options->lastFailed) {
            if (!$cacheResult) {
                CliOutput::line('Option --last-failed needs the result cache; remove --do-not-cache-result.');

                return 1;
            }

            $groups = $this->lastFailedGroups($groups, $cache);
        }

        $groups = TestLocation::select($groups, $locations);

        // A located path that selects nothing named a test that is not
        // there: the run could not proceed, like a path that does not exist.
        if (is_string($groups)) {
            CliOutput::line($groups);

            return 2;
        }

        // Listing answers a question about the suite rather than running
        // it, so it prints the selection as narrowed and stops — every
        // selecting option above still applies, which is what makes
        // `--list-tests --group slow` the useful form.
        if ($options->list !== null) {
            $this->printListing($options->list, $groups, $configuration, $workingDirectory);

            return 0;
        }

        // Prepare, before any check reads the cache (D-205): what another
        // Crucible wrote is flushed, and the declarations are written as data.
        $cachePath = $workingDirectory->absolute($cacheDirectory);
        $flushed   = CacheManifest::flushOtherVersion($cachePath);

        if ($flushed !== null) {
            CliOutput::line(sprintf('Cache written by Crucible %s, flushed for %s.', $flushed, Version::NUMBER));
        }

        DeclaredNamesFile::write($cachePath, $configuration);

        if ($wipExcluded > 0) {
            CliOutput::line(sprintf(
                '%d work-in-progress test%s excluded (--no-wip).',
                $wipExcluded,
                $wipExcluded === 1 ? '' : 's',
            ));
        }

        $vitestShard = null;

        if ($options->shard !== null) {
            $shard = Shard::fromString($options->shard);

            if (!$shard instanceof Shard) {
                CliOutput::line(sprintf('Option --shard expects M/N with 1 <= M <= N, got "%s".', $options->shard));

                return 1;
            }

            $groups      = $shard->apply($groups);
            $vitestShard = $shard->index . '/' . $shard->total;
        }

        $vitestSuites = array_map(
            static fn(VitestSuite $suite): VitestSuite => $suite->sharded($vitestShard)->onlyLastFailed($options->lastFailed),
            $vitestSuites,
        );

        // A JS-only change (D-080) leaves no PHP group but an affected
        // Vitest suite: the run proceeds so the suite folds in through
        // the after-tests hook, bracketed by the normal run:start/finish.
        if ($groups === [] && $vitestSuites === [] && $typeSuites === []) {
            // An empty todo listing is a healthy answer, not a failed
            // selection — the D-036 distinction ('No tests are
            // affected' exits 0 where 'No tests found' exits 1).
            if ($options->todos || $options->assignee !== null || $options->issue !== null) {
                CliOutput::line('No todos match.');

                return 0;
            }

            $incumbent = $this->incumbentTestClasses($workingDirectory);

            CliOutput::line($incumbent === 0
                ? 'No tests found.'
                : sprintf('No tests found: %d test class%s extend%s PHPUnit\\Framework\\TestCase, which runs only with ->phpunitCompatibility().', $incumbent, $incumbent === 1 ? '' : 'es', $incumbent === 1 ? 's' : ''));

            // Failing on an empty suite is the default, here as in the
            // spec; --do-not-fail-on-empty-test-suite is what a repository
            // with an optional suite reaches for.
            return ($options->failOnEmptyTestSuite ?? $configuration->failOnEmptyTestSuite) ? 1 : 0;
        }

        // Repeat before scheduling, so the repetitions are ordinary
        // members of the plan: ordered, counted, and dispatched like
        // any other test.
        $groups = Repetition::apply($groups, $overrides->repeat);
        $groups = (new Scheduler($order, $seed, $cache, $overrides->resolveDependencies ?? true))->schedule($groups);

        // The D-071 completeness half the CLI owns: whether any option
        // narrowed the plan below the configured suite. The other half
        // — did every planned test finish — is the runner's, and only
        // both together mark run:finish complete (the pruning gate).
        $fullSuite = $options->filter === null
            && $options->groups === []
            && $options->excludeGroups === []
            && !$options->todos
            && $options->assignee === null
            && $options->issue === null
            && !$options->noWip
            && $options->testsuite === null
            && $options->changed === null
            && !$options->dirty
            && $options->related === []
            && $options->testSuffixes === []
            && $options->shard === null
            && $options->excludeFilter === null
            && $options->excludeTestsuite === []
            && $options->covers === []
            && $options->uses === []
            && $options->requiresPhpExtension === []
            && $options->runTestIds === []
            && $options->testIdFilterFile === null
            && $options->testFilesFile === null
            && $options->paths === []
            && !$options->lastFailed
            && !$options->flakes;

        // Obsolete-snapshot pruning (D-071): subscription-gated to
        // update runs — recording and pruning share D-042's one
        // explicit posture — and self-gated on the complete flag, so
        // a filtered -u run still updates only what it ran.
        if ($options->updateSnapshots) {
            $testFiles = [];

            foreach ($groups as $group) {
                foreach ($group->tests as $test) {
                    $testFiles[$test->id->file] = true;
                }
            }

            $emitter->subscribe(new SnapshotPruner($workingDirectory, array_keys($testFiles)));
        }

        $parallel = max(1, $options->parallel ?? 1);

        // Inline-snapshot recording (D-076) rewrites the test source, so
        // it is permitted only on a fully sequential run — never from a
        // worker, and never while parallel workers might touch the same
        // file. The same $runner backs the supervisor's in-process
        // portion, so the flag is false whenever the isolated path runs.
        $sequential = $parallel <= 1 && !$options->processIsolation && !$this->needsProcessIsolation($groups);

        $baselineFile = $overrides->baselineFile
            ?? $workingDirectory->absolute($cacheDirectory) . '/deprecations-baseline.json';

        $runnerOptions = RunnerOptions::fromConfiguration(
            $configuration,
            stopOnDefect: $options->stopOnDefect,
            stopOnError: $options->stopOnError,
            stopOnFailure: $options->stopOnFailure,
            stopOnRisky: $options->stopOnRisky,
            stopOnSkipped: $options->stopOnSkipped,
            stopOnIncomplete: $options->stopOnIncomplete,
            stopOnDeprecation: $options->stopOnDeprecation,
            stopOnNotice: $options->stopOnNotice,
            stopOnWarning: $options->stopOnWarning,
            projectDirectories: $this->projectDirectories($configuration, $workingDirectory),
            workingDirectory: $workingDirectory,
            deprecationBaseline: $options->updateDeprecationsBaseline || $overrides->ignoreBaseline === true
                ? []
                : DeprecationBaseline::load($baselineFile),
            retries: $options->retries,
            propertyFailures: $cacheResult ? PropertyFailures::load($propertyFile) : [],
            updateSnapshots: $options->updateSnapshots,
            strictCoverage: $options->strictCoverage ? true : null,
            fullSuite: $fullSuite,
            inlineSnapshotRewrite: $options->updateSnapshots && $sequential,
            overrides: $overrides,
        );

        // The browser tier's ambient runtime (default OFF; the gate
        // itself lives in Session::start). --browser/--debug override
        // the configured engine and headed posture for this run.
        $browserConfiguration = $configuration->browser;

        if ($options->browser !== null || $options->debug) {
            $engine = $options->browser === null
                ? $browserConfiguration->engine
                : BrowserEngine::tryFrom($options->browser);

            if ($engine === null) {
                CliOutput::line(sprintf('Unknown --browser "%s" (chrome, firefox, safari).', $options->browser));

                return 1;
            }

            $browserConfiguration = new BrowserConfiguration(
                $browserConfiguration->enabled,
                $engine,
                $browserConfiguration->timeoutMs,
                $browserConfiguration->playwrightRoot,
                $options->debug || $browserConfiguration->headed,
                $browserConfiguration->requestHandler,
            );
        }

        Browsing::configure($browserConfiguration, $workingDirectory);
        Architecture::configure($configuration->source, $workingDirectory);
        Expectation::configure($configuration->quirks);

        // Coverage (D-041) is strictly opt-in: a driver window per
        // test costs real time, and a driver is an install decision.
        $collector         = null;
        $coverageDirectory = null;

        if ($options->wantsCoverage()) {
            $driver = DriverFactory::detect($options->coverageBranch, $options->pathCoverage);

            if (is_string($driver)) {
                CliOutput::line('Coverage: ' . $driver);

                return 1;
            }

            $scope = $postRun->coverageScope($configuration, $workingDirectory, $overrides->coverageFilter);

            if ($scope === []) {
                CliOutput::line('Coverage: configure ->source(include: [...]) — the source scope is the coverage scope.');

                return 1;
            }

            $collector         = new CoverageCollector($driver, $scope, $postRun->testScope($configuration, $workingDirectory));
            $coverageDirectory = $workingDirectory->absolute($cacheDirectory) . '/coverage.tmp';

            if (!is_dir($coverageDirectory)) {
                mkdir($coverageDirectory, 0o777, true);
            }

            $stale = glob($coverageDirectory . '/*.json');

            foreach ($stale === false ? [] : $stale as $leftover) {
                unlink($leftover);
            }
        }

        // Shared with the supervisor: a prerequisite that runs here, in
        // the in-process remainder, still has to reach a dependent that
        // runs in a worker.
        // Extensions are dispatched by role (D-078): a Check inspects
        // the project before the tests (D-204), exactly like a command
        // gate but in-process. The around-test role (D-172) brackets every test
        // the runner executes, so it is resolved before the runner is
        // built. The spec's --extension registers a plugin by class
        // name for one run; ->extension() registers an instance for
        // every run. Both end up in the same role dispatch, so a
        // CLI-registered extension is indistinguishable from a
        // configured one once it is here — except that a CLI-registered
        // around-test hook runs only in this process: a bare class name
        // cannot carry the project wiring a transaction hook needs, and
        // configured instances already cover that use in every worker.
        $registered = $this->extensionsFromCli($options);

        if (is_string($registered)) {
            CliOutput::line($registered);

            return 1;
        }

        $extensions = $options->noExtensions ? [] : [...$configuration->extensions, ...$registered];

        $around = array_values(array_filter(
            $extensions,
            static fn(Extension $extension): bool => $extension instanceof AroundEachTest,
        ));

        $dependencyValues = new DependencyValues();
        $runner           = new TestRunner(
            $emitter,
            $runnerOptions,
            coverage: $collector,
            dependencies: $dependencyValues,
            aroundEachTest: $around,
        );
        $summary = null;

        // Run-scoped checks run inside the run bracket. Static ones go first,
        // right after run:start: a static failure makes the tests' verdict
        // worth little, and under a stop option the run ends there (D-204).
        // A check that reads what this run's tests produce goes after them.
        $checks = array_values(array_filter(
            $extensions,
            static fn(Extension $extension): bool => $extension instanceof Check,
        ));
        $vitest    = $vitestSuites;
        $types     = $typeSuites;
        $typeCache = $workingDirectory->absolute($cacheDirectory);

        if ($options->observeTypes) {
            $checks[] = new ObservedTypesCheck($typeCache);
        }

        $produced = [];

        if ($coverageDirectory !== null) {
            $produced[] = TestOutput::Coverage;
        }

        if ($options->observeTypes) {
            $produced[] = TestOutput::ObservedTypes;
        }

        $staticChecks = [];
        $afterChecks  = [];

        foreach ($checks as $check) {
            $readsThisRun = $check instanceof ReadsTestOutput
                && array_filter($check->reads(), static fn(TestOutput $output): bool => in_array($output, $produced, true)) !== [];

            if ($readsThisRun) {
                $afterChecks[] = $check;
            } else {
                $staticChecks[] = $check;
            }
        }

        $stopOn             = $runnerOptions->stopOn();
        $stoppedBeforeTests = false;

        $beforeTests = $configuration->commandGates === [] && $staticChecks === []
            ? null
            : static function () use ($emitter, $configuration, $staticChecks, $workingDirectory, $stopOn, &$stoppedBeforeTests): bool {
                foreach ((new CheckRunner($emitter))->run($configuration->commandGates, $staticChecks, $workingDirectory) as $outcome) {
                    if ($stopOn->matches($outcome)) {
                        $stoppedBeforeTests = true;
                    }
                }

                return $stoppedBeforeTests;
            };

        $afterTests = $afterChecks === [] && $vitest === [] && $types === []
            ? null
            : static function () use ($emitter, $afterChecks, $vitest, $types, $typeCache, $workingDirectory): ?RunSummary {
                // JS tests and type tests are tests: their test:finish
                // events lead, then the checks that read this run's output.
                // Their deltas fold into the tally; checks vote the exit
                // code instead.
                $delta = $vitest === [] ? null : (new VitestRunner($emitter))->run($vitest, $workingDirectory);

                if ($types !== []) {
                    $typed = (new TypeTestRunner($emitter, $typeCache))->run($types, $workingDirectory);
                    $delta = $delta instanceof RunSummary ? $delta->plus($typed) : $typed;
                }

                (new CheckRunner($emitter))->run([], $afterChecks, $workingDirectory);

                return $delta;
            };

        $missingCoverageArtifacts = 0;

        // A JS-only run (D-080) has no PHP group to parallelize or
        // isolate: the sequential runner opens the stream, the folded
        // Vitest suite fills it. Only PHP groups drive the supervisor.
        if ($groups !== [] && ($parallel > 1 || $options->processIsolation || $this->needsProcessIsolation($groups))) {
            $binary = realpath($argv[0] ?? '');

            if ($binary === false) {
                CliOutput::line('Cannot resolve the crucible binary path for worker processes.');

                return 1;
            }

            // Named throughout: the supervisor takes two dozen arguments
            // and a new one inserted mid-list would otherwise shift every
            // argument after it into the wrong parameter, silently.
            $supervisor = new Supervisor(
                emitter: $emitter,
                inProcessRunner: $runner,
                history: $cache,
                parser: new EventParser(),
                crucibleBinary: $binary,
                configurationPath: $loaded->path,
                workingDirectory: $workingDirectory,
                order: $order,
                seed: $seed,
                parallel: $parallel,
                watchdogSeconds: $configuration->watchdogSeconds,
                retries: $options->retries,
                coverageDirectory: $coverageDirectory,
                updateSnapshots: $options->updateSnapshots,
                coverageBranch: $options->coverageBranch,
                pathCoverage: $options->pathCoverage,
                strictCoverage: $options->strictCoverage ? true : null,
                browserOverride: $options->browser === null || $options->browser === '' ? null : $options->browser,
                debugOverride: $options->debug,
                fullSuite: $fullSuite,
                overrides: $overrides,
                includePaths: $options->includePaths,
                processIsolation: $options->processIsolation,
                dependencyValues: $dependencyValues,
                paths: $paths,
                noExtensions: $options->noExtensions,
                stopOn: $runnerOptions->stopOn(),
                fullDiscovery: $workerDiscovery->fullDiscovery,
                onlySuites: $options->testsuite,
                exceptSuites: $options->excludeTestsuite,
                suffixes: $options->testSuffixes,
                preload: $workerDiscovery->preload,
            );

            $summary                  = $supervisor->run($groups, $afterTests, $beforeTests);
            $missingCoverageArtifacts = $supervisor->missingCoverageArtifacts();
        } else {
            $summary = $runner->run($groups, $afterTests, $beforeTests);
        }

        // Apply buffered inline-snapshot rewrites (D-076) once the run
        // is over — the tests are done, so no source file is mid-read.
        // Only a sequential run ever records intents (the gate above).
        if (InlineSnapshotWriter::hasPending()) {
            $written = InlineSnapshotWriter::flush();

            if ($written > 0) {
                print sprintf('Inline snapshots: %d written.', $written) . PHP_EOL;
            }
        }

        $coverageFloorBreaches = [];

        if ($missingCoverageArtifacts > 0) {
            $coverageFloorBreaches[] = sprintf(
                'Coverage: %d worker artifact(s) are missing; the result describes only part of the run and cannot meet a floor.',
                $missingCoverageArtifacts,
            );
        }

        if ($collector instanceof CoverageCollector) {
            $reported = $postRun->reportCoverage(
                $collector,
                $options,
                $workingDirectory,
                $cacheDirectory,
                $this->sizedRecords($testRecords->records(), $groups),
                $coverageTargets,
            );

            $coverageFloorBreaches = [
                ...$coverageFloorBreaches,
                ...$postRun->coverageTargetFloors($reported, $coverageTargets, $options->minCoverage),
            ];

            // Named targets answer one by one; the pooled total is still
            // what a run with no names (or a bare path) is judged on.
            if ($coverageTargets->judgesPooledTotal()) {
                $pooled = $postRun->coverageFloor($reported, $options->minCoverage);

                if ($pooled !== null) {
                    $coverageFloorBreaches[] = $pooled;
                }
            }
        }

        if ($options->updateDeprecationsBaseline) {
            // Merge, don't rewrite: workers suppress already-baselined
            // deprecations at capture, so a rewrite from visible ones
            // would silently drop acknowledged entries.
            DeprecationBaseline::save($baselineFile, $issueLog->issues(), DeprecationBaseline::load($baselineFile));

            printf('Deprecations baseline written to %s.' . PHP_EOL, $baselineFile);
        } elseif ($options->generateBaseline !== null) {
            // A generate is not a merge: the run read no baseline, so what
            // it saw is the whole truth and writing it fresh is correct.
            DeprecationBaseline::save($baselineFile, $issueLog->issues());

            printf('Deprecations baseline written to %s.' . PHP_EOL, $baselineFile);
        }

        // --no-output silences the post-run block without changing it: the
        // breaches still count, the checks still vote. An output switch
        // must not be able to change a verdict, so the work runs either
        // way and only what it wrote is discarded.
        if ($options->noOutput) {
            ob_start();
        }

        $postRun->printIssueDisplays($options, $issueLog, $outcomeLog, $viewListsIssues);

        $breaches = $postRun->thresholdBreaches($configuration, $issueLog);

        foreach ($coverageFloorBreaches as $breach) {
            $breaches[] = $breach;
        }

        foreach ($breaches as $breach) {
            print $breach . PHP_EOL;
        }

        foreach ($reportWriter?->unwritten() ?? [] as $problem) {
            print $problem . PHP_EOL;
        }

        if ($snapshotLog->created() > 0 || $snapshotLog->updated() > 0) {
            printf('Snapshots: %d created, %d updated.' . PHP_EOL, $snapshotLog->created(), $snapshotLog->updated());
        }

        $postRun->printFlakiness($flakiness);
        $postRun->printFailuresOutsideDiff($flakiness, $cache, $configuration, $options, $workingDirectory, $cacheDirectory);

        // Run-scoped checks (command gates) already ran inside the run
        // bracket and rode the stream; here we print their separate
        // tally and let a failing one vote the exit code with its reason.
        $checkFailed = $postRun->printChecks($checkLog);

        if ($stoppedBeforeTests) {
            $planned = 0;

            foreach ($groups as $group) {
                $planned += count($group->tests);
            }

            printf(
                'Tests not run: %d. A check failed before them, and the stop options end the run there.' . PHP_EOL,
                $planned,
            );
        }

        if ($options->noOutput) {
            ob_end_clean();
        }

        $exitCode = $postRun->exitCode($summary, $configuration, $options, $flakiness, $issueLog);

        return $breaches !== [] || $checkFailed ? max(1, $exitCode) : $exitCode;
    }


    /**
     * The run's clock. `--reproducible` freezes it at `SOURCE_DATE_EPOCH`
     * when the environment names one — a real date, the source's, which
     * is identical for everyone reproducing the same commit — and at the
     * epoch otherwise, for the formats whose timestamp attribute is
     * required and so cannot simply be left out.
     *
     * Everything that stamps a time already routes through this, so one
     * choice here settles the event stream, both report renderers and
     * all four coverage writers at once.
     */
    private function clockFor(CliOptions $options): Clock
    {
        return $options->reproducible ? SourceDateEpoch::clock() : new SystemClock();
    }

    /**
     * Project files a require added to PHP's include list, canonical and
     * native, so a configuration or bootstrap helper joins the
     * environment paths impact selection widens on.
     *
     * @param list<string> $before get_included_files() before the require
     * @param list<string> $after  get_included_files() after it
     *
     * @return list<non-empty-string>
     */
    private function projectIncludes(array $before, array $after, string $projectRoot): array
    {
        $known = [];

        foreach ($before as $file) {
            $known[$file] = true;
        }

        $root   = rtrim(WorkingDirectory::native($projectRoot), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        $inside = [];

        foreach ($after as $file) {
            if (isset($known[$file])) {
                continue;
            }

            $real = realpath($file);

            if ($real === false) {
                continue;
            }

            $native = WorkingDirectory::native($real);

            if (str_starts_with($native, $root)) {
                $inside[$native] = true;
            }
        }

        return array_keys($inside);
    }

    /**
     * The directory prefixes that count as "own code" for deprecation
     * attribution: the configured test suites plus the source
     * include list.
     *
     *
     * @return list<non-empty-string>
     */
    private function projectDirectories(Configuration $configuration, WorkingDirectory $workingDirectory): array
    {
        $prefixes = [];

        foreach ($configuration->testSuites as $suite) {
            foreach ($suite->directories as $directory) {
                $prefixes[] = $workingDirectory->absolute($directory) . '/';
            }

            foreach ($suite->files as $file) {
                $prefixes[] = $workingDirectory->absolute($file);
            }
        }

        foreach ($configuration->source->includeDirectories as $directory) {
            $prefixes[] = $workingDirectory->absolute($directory) . '/';
        }

        foreach ($configuration->source->includeFiles as $file) {
            $prefixes[] = $workingDirectory->absolute($file);
        }

        return array_values(array_unique($prefixes));
    }

    /**
     * The folded JS suites answer to the same selection as the PHP ones
     * (D-125). `--testsuite` and `--exclude-testsuite` select them by
     * name. An option that only selects PHP tests — a name filter, a
     * group, a test id — leaves an unnamed JS suite out and says so,
     * because arming one PHP test must not wait on the whole JS suite.
     * Named with `--testsuite`, a JS suite runs and takes `--filter`
     * through to `vitest -t`. The type-test suites (D-130) follow the same
     * rules: they are folded suites too.
     *
     * @template TSuite of VitestSuite|TypeTestSuite
     *
     * @param list<TSuite>     $suites
     * @param non-empty-string $kind   how the note names them
     *
     * @return list<TSuite>
     */
    private function foldedSelection(CliOptions $options, array $suites, string $kind): array
    {
        // Paths name exactly what runs, --testsuite included (D-152).
        if ($options->paths !== []) {
            return [];
        }

        $selected = [];
        $left     = [];

        $phpOnly = array_keys(array_filter([
            '--filter'                 => $options->filter !== null,
            '--group'                  => $options->groups !== [],
            '--covers'                 => $options->covers !== [],
            '--uses'                   => $options->uses !== [],
            '--requires-php-extension' => $options->requiresPhpExtension !== [],
            '--run-test-id'            => $options->runTestIds !== [],
            '--test-id-filter-file'    => $options->testIdFilterFile !== null,
            '--test-files-file'        => $options->testFilesFile !== null,
            '--todos'                  => $options->todos || $options->assignee !== null || $options->issue !== null,
        ]));

        foreach ($suites as $suite) {
            if (in_array($suite->name, $options->excludeTestsuite, true)) {
                continue;
            }

            if ($options->testsuite !== null) {
                if (in_array($suite->name, $options->testsuite, true)) {
                    $selected[] = $suite;
                }

                continue;
            }

            if ($phpOnly !== []) {
                $left[] = $suite->name;

                continue;
            }

            $selected[] = $suite;
        }

        if ($left !== []) {
            CliOutput::line(sprintf(
                '%s %s not run: %s selects PHP tests. Add --testsuite %s to run it too.' . PHP_EOL,
                $kind,
                implode(', ', array_map(static fn(string $name): string => '"' . $name . '"', $left)),
                implode(', ', $phpOnly),
                $left[0],
            ));
        }

        return $selected;
    }

    /**
     * Whether the change set can change a type test's verdict (D-130):
     * PHP source or the analyser's configuration. A deletion is answered
     * by its name alone — the file is gone before this runs — and an
     * entry the name cannot settle (no extension at all: a directory, a
     * gitlink, a suffix-less config) keeps the suites, because a false
     * green is the failure this filter exists to prevent.
     *
     * @param list<non-empty-string> $files   the changed files that still exist, absolute
     * @param list<non-empty-string> $deleted the deleted ones, repository-relative
     */
    private function typesCanChange(array $files, array $deleted): bool
    {
        foreach ($files as $file) {
            // A changed directory is a gitlink (submodule); its contents
            // are invisible to the analysis, so keep the type tier.
            if (is_dir($file) || $this->isTypeAnalysisInput($file)) {
                return true;
            }
        }

        foreach ($deleted as $name) {
            if ($this->isTypeAnalysisInput($name) || !str_contains(basename($name), '.')) {
                return true;
            }
        }

        return false;
    }

    /**
     * A path the type tier reads: PHP source (a type test asserts
     * something about it), PHPStan's own configuration — the three
     * names it looks for, `phpstan.neon`, `phpstan.neon.dist` and
     * `phpstan.dist.neon`, plus the `.neon` files they include —
     * the Composer manifests that change which types are installed,
     * and the `.stub` files PHPStan loads in place of them.
     */
    private function isTypeAnalysisInput(string $path): bool
    {
        $name = basename($path);

        return str_ends_with($path, '.php')
            || str_ends_with($path, '.neon')
            || str_ends_with($path, '.neon.dist')
            || str_ends_with($path, '.stub')
            || $name === 'composer.json'
            || $name === 'composer.lock';
    }

    /**
     * The params a run computes for whichever view it selects.
     *
     * Not user configuration — engine-computed from the command line the
     * same run already resolved — so they are injected rather than
     * declared, the way a subscriber's log path is. A view that does not
     * declare one never receives it.
     *
     * @return array<string, bool|int|string|null>
     */
    private function viewParams(CliOptions $options, Configuration $configuration, string $configurationPath): array
    {
        return [
            'colors'        => $this->colorsEnabled($options, $configuration),
            'columns'       => $options->columns,
            'progress'      => !$options->noProgress,
            'results'       => !$options->noResults,
            'reverseList'   => $options->reverseList,
            'compact'       => $options->compact,
            'configuration' => $configurationPath,
            'issues'        => implode(',', $this->listedIssueKinds($options, $configuration)),
            'aliased'       => $this->aliasedNames($configuration),
        ];
    }

    /**
     * The project's test classes discovery loaded and left out because they
     * extend the real PHPUnit's TestCase, the compatibility aliases being
     * off (D-156). Counted from what is already loaded: nothing runs again.
     */
    private function incumbentTestClasses(WorkingDirectory $workingDirectory): int
    {
        $incumbent = \PHPUnit\Framework\TestCase::class;

        // With the aliases loaded the name is Crucible's own TestCase, and nothing was left out.
        if (PhpUnitCompatibility::isLoaded() || !class_exists($incumbent, false)) {
            return 0;
        }

        $vendor = $workingDirectory->path . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR;
        $count  = 0;

        foreach (get_declared_classes() as $class) {
            if (!is_subclass_of($class, $incumbent)) {
                continue;
            }

            $reflection = new ReflectionClass($class);
            $file       = $reflection->getFileName();

            if (!$reflection->isAbstract() && is_string($file) && str_starts_with($file, $workingDirectory->path . DIRECTORY_SEPARATOR) && !str_starts_with($file, $vendor)) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * The issue kinds the run lists (D-154): ✓ PHPUnit 13.4.3 lists a kind
     * when --display-* asks, and also, unasked, when the run fails on it.
     *
     * @return list<non-empty-string>
     */
    private function listedIssueKinds(CliOptions $options, Configuration $configuration): array
    {
        return array_keys(array_filter([
            IssueKind::Deprecation->value => $options->displayDeprecations || ($options->failOnDeprecation ?? $configuration->failOnDeprecation),
            IssueKind::Notice->value      => $options->displayNotices || ($options->failOnNotice ?? $configuration->failOnNotice),
            IssueKind::Warning->value     => $options->displayWarnings || ($options->failOnWarning ?? $configuration->failOnWarning),
        ]));
    }

    /**
     * The grid, opened before discovery so discovery happens on it.
     *
     * ⚠ Selected here with the Pest printer preference still unknown,
     * because a `Pest.php` declares it while discovery loads it. That
     * preference can only turn testdox OFF — {@see MapView::isDefaultFor()}
     * is then reached by MORE runs, never fewer — so a provisional
     * answer of "grid" is never overturned by the real one, and a frame
     * opened on it is never opened in error.
     */
    private function openGrid(CliOptions $options, Configuration $configuration, string $configurationPath): ?MapView
    {
        if ($options->noOutput || $options->view !== null && !MapView::isDefaultFor($options->view, false, false, Runtime::terminal())) {
            return null;
        }

        if (!MapView::isDefaultFor($options->view, $options->testdox ?? $configuration->testdox, $options->teamcity === true, Runtime::terminal())) {
            return null;
        }

        $key    = $options->view ?? MapView::DEFAULT_KEY;
        $params = $configuration->progressViews[$key]['params'] ?? [];

        // What the map takes, read from its own #[ProgressView]: a list
        // kept here drifted once, and the param it missed reached every
        // view but the default one.
        $declared = array_column((new ProgressViewRegistry([$key => ['class' => MapView::class, 'params' => []]]))->describe($key)->params, 'name');

        foreach ($this->viewParams($options, $configuration, $configurationPath) as $name => $value) {
            if ($value !== null && in_array($name, $declared, true)) {
                $params[$name] = $value;
            }
        }

        // Parenthesised: member access straight off `new` without them is PHP
        // 8.4 syntax, and the floor is 8.3 — this line was a parse error there.
        $view = (new ProgressViewRegistry([$key => ['class' => MapView::class, 'params' => $params]]))
            ->resolve($key, $options->stderr ? STDERR : STDOUT);

        if (!$view instanceof MapView) {
            return null;
        }

        $view->opening('discovering tests…');

        return $view;
    }

    private function colorsEnabled(CliOptions $options, Configuration $configuration): bool
    {
        $when = $options->colors ?? ($configuration->colors ? 'auto' : 'never');

        return match ($when) {
            'always' => true,
            'never'  => false,
            default  => stream_isatty(STDOUT),
        };
    }

    /**
     * @param list<TestGroup> $groups
     */
    private function needsProcessIsolation(array $groups): bool
    {
        foreach ($groups as $group) {
            foreach ($group->tests as $test) {
                if ($test->metadata->has(RunInSeparateProcess::class)
                    || $test->metadata->has(RunClassInSeparateProcess::class)
                    || $test->metadata->has(RunTestsInSeparateProcesses::class)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * The foreign names the configuration declares (D-200), loaded before
     * the bootstrap so the aliases win the namespace. Returns the
     * user-facing note instead of printing it — worker processes must keep
     * their protocol channel separate from user output.
     */
    private function applyCompatibilityPolicy(Configuration $configuration): ?string
    {
        return ProcessSetup::compatibility($configuration);
    }

    /**
     * The header line that says Crucible's classes answer another
     * package's names, so a reader of the output knows (D-200); null when
     * nothing is declared.
     */
    private function aliasedNames(Configuration $configuration): ?string
    {
        $names = [];

        foreach ([ForeignNames::PhpUnit, ForeignNames::Mockery] as $foreign) {
            if ($foreign->isDeclaredIn($configuration)) {
                $names[$foreign->label()] = $foreign->declaration();
            }
        }

        if ($names === []) {
            return null;
        }

        return sprintf(
            'Aliased: %s names, answered by Crucible (%s)',
            implode(' and ', array_keys($names)),
            implode(', ', $names),
        );
    }

    /**
     * The wordmark, set up to sweep with a label beside it.
     *
     * Slower than a spinner on purpose: a sweep reads as one movement
     * across the mark, and at a spinner's rate it reads as a flicker.
     */
    private function discoveryMark(): Splash
    {
        $splash           = new Splash(Runtime::terminal(), '◆ crucible');
        $splash->interval = self::DISCOVERY_FRAME_MS;
        $splash->suffix   = ConsoleStyle::none()->dim()->toAnsi() . '  discovering tests…' . "\e[0m";

        return $splash;
    }

    /**
     * Worker mode: manifest on stdin, NDJSON events on the channel named
     * by `CRUCIBLE_WORKER_EVENTS` (fd 3 on POSIX, a file on Windows), and
     * nothing else — no banner, no reporter. The exit code does not carry
     * test results; the run:finish event is the completion handshake the
     * supervisor trusts.
     */
    public function worker(): int
    {
        $postRun  = new PostRunReport();
        $manifest = WorkerManifest::fromJson((string) stream_get_contents(STDIN));

        if (!$manifest instanceof WorkerManifest) {
            fwrite(STDERR, 'Invalid worker manifest.' . PHP_EOL);

            return 2;
        }

        $cwd = getcwd();

        if ($cwd === false) {
            fwrite(STDERR, 'Cannot determine the current working directory.' . PHP_EOL);

            return 2;
        }

        $workingDirectory = new WorkingDirectory($cwd);

        try {
            $loaded = (new Loader())->load($workingDirectory, $manifest->configuration);
            // The note, if any, was already shown by the supervisor.
            $this->applyCompatibilityPolicy($loaded->configuration);
        } catch (Exception $e) {
            fwrite(STDERR, $e->getMessage() . PHP_EOL);

            return 2;
        }

        $configuration = $loaded->configuration;

        // The ParaTest-compatible parallel contract: tokens must be in
        // the environment before the bootstrap loads, because
        // frameworks read them while booting (Laravel's
        // ParallelTesting keys databases and caches by TEST_TOKEN).
        if ($manifest->testToken !== null) {
            $this->exportEnv('TEST_TOKEN', (string) $manifest->testToken);
        }

        if ($manifest->uniqueTestToken !== null) {
            $this->exportEnv('UNIQUE_TEST_TOKEN', $manifest->uniqueTestToken);
        }

        // #[PreserveGlobalState(true)]: the parent's constants and
        // globals, restored *before* the bootstrap, so a bootstrap that
        // sets the same name still wins — the spec's ordering, and the
        // one that keeps a worker's own setup authoritative.
        GlobalStateExport::fromJson($manifest->globalState)?->restore();

        $this->applyPhpSettings($configuration, $workingDirectory, $manifest->overrides, $manifest->includePaths);

        // Cold mutation (D-082): when the parent injected a mutant into the
        // environment, arm its autoloader before discovery so the mutated
        // class loads in place of the original. A no-op for ordinary
        // workers. This is the portable path — no fork, so it runs where
        // the warm path (pcntl/posix) cannot.
        MutationAutoloader::fromEnvironment();

        // A worker's own clock is never asked for, whatever the run was
        // configured with: its envelope timestamps reach the supervisor
        // as NDJSON and the supervisor stamps the report from its own
        // emitter. Verified by running --parallel --reproducible twice
        // and comparing the reports byte for byte.
        // Events travel on stderr behind a per-frame marker, not on
        // stdout: what the bootstrap, discovery or a test writes to
        // stdout — even a `fwrite(STDOUT)` with no newline — cannot
        // corrupt a frame, and user stderr shares the pipe in write
        // order, which is what the D-124 attribution reads.
        $emitter = new Emitter(new SystemClock());
        $emitter->subscribe(new NdjsonWriter(STDERR, WorkerProcess::EVENT_MARKER));

        try {
            // The manifest's units already name what this worker owes,
            // so discovery routes exactly those files - the same
            // per-file rules the parent's pass used, the same ids out -
            // instead of re-reading and re-requiring the entire
            // configured suite before discarding all but one file of
            // it. Every data provider executes once for this worker's
            // own files, not once per file in the project. A manifest
            // with no units (the run selected nothing) keeps the
            // parent's own answer: discover what the CLI paths say.
            $unitFiles = [];

            foreach ($manifest->units as $unit) {
                $native = WorkingDirectory::native($workingDirectory->absolute($unit->file));

                if (!in_array($native, $unitFiles, true)) {
                    $unitFiles[] = $native;
                }
            }

            $ownUnits = !$manifest->fullDiscovery && $unitFiles !== [];

            // What the parent's discovery loaded, loaded here first and in
            // its order, so this process declares what the sequential run
            // declares before any test can name it (D-180). Each file only
            // declares; the parent checked.
            if ($ownUnits) {
                foreach ($manifest->preload as $file) {
                    require_once WorkingDirectory::native($workingDirectory->absolute($file));
                }
            }

            $discoverer = new TestDiscoverer();
            $groups     = $manifest->filter(
                $ownUnits
                    ? $discoverer->discoverUnits(
                        $configuration,
                        $workingDirectory,
                        $unitFiles,
                        inlineScan: $manifest->onlySuites === null && $manifest->paths === [],
                    )
                    : $discoverer->discover(
                        $configuration,
                        $workingDirectory,
                        $manifest->onlySuites,
                        $manifest->exceptSuites,
                        $manifest->suffixes,
                        $manifest->paths,
                    ),
            );
        } catch (Exception $e) {
            fwrite(STDERR, $e->getMessage() . PHP_EOL);

            return 2;
        }

        // Ordering reads the cache; persistence stays with the
        // supervisor, which sees every result on the merged stream.
        // What a worker orders is its own unit: with the default (and
        // every non-history) ordering the file would answer questions
        // this process never asks, so only the two that read it — and
        // only when recording is on — pay for the read and the decode.
        $cacheFile = $workingDirectory->absolute($configuration->cacheDirectory) . '/results.json';
        $cache     = $configuration->cacheResult && $manifest->order->needsHistory()
            ? ResultCache::load($cacheFile)
            : new ResultCache();

        $groups = Repetition::apply($groups, $manifest->overrides->repeat);
        $groups = (new Scheduler(
            $manifest->order,
            $manifest->seed,
            $cache,
            $manifest->overrides->resolveDependencies ?? true,
        ))->schedule($groups);

        $runnerOptions = RunnerOptions::fromConfiguration(
            $configuration,
            stopOnDefect: $manifest->stopOn->defect,
            stopOnError: $manifest->stopOn->error,
            stopOnFailure: $manifest->stopOn->failure,
            stopOnRisky: $manifest->stopOn->risky,
            stopOnSkipped: $manifest->stopOn->skipped,
            stopOnIncomplete: $manifest->stopOn->incomplete,
            stopOnDeprecation: $manifest->stopOn->deprecation,
            stopOnNotice: $manifest->stopOn->notice,
            stopOnWarning: $manifest->stopOn->warning,
            projectDirectories: $this->projectDirectories($configuration, $workingDirectory),
            workingDirectory: $workingDirectory,
            deprecationBaseline: $manifest->overrides->ignoreBaseline === true
                ? []
                : DeprecationBaseline::load(
                    $manifest->overrides->baselineFile
                        ?? $workingDirectory->absolute($configuration->cacheDirectory) . '/deprecations-baseline.json',
                ),
            retries: $manifest->retries,
            propertyFailures: $configuration->cacheResult
                ? PropertyFailures::load($workingDirectory->absolute($configuration->cacheDirectory) . '/property-failures.json')
                : [],
            updateSnapshots: $manifest->updateSnapshots,
            strictCoverage: $manifest->strictCoverage,
            overrides: $manifest->overrides,
        );

        // Workers read the browser tier from the configuration file;
        // the CLI --browser/--debug overrides ride the manifest so a
        // parallel run behaves like its sequential twin (D-064).
        $workerBrowser = $configuration->browser;

        if ($manifest->browser !== null || $manifest->debug) {
            $engine = $manifest->browser === null
                ? $workerBrowser->engine
                : BrowserEngine::tryFrom($manifest->browser);

            if ($engine instanceof BrowserEngine) {
                $workerBrowser = new BrowserConfiguration(
                    $workerBrowser->enabled,
                    $engine,
                    $workerBrowser->timeoutMs,
                    $workerBrowser->playwrightRoot,
                    $manifest->debug || $workerBrowser->headed,
                    $workerBrowser->requestHandler,
                );
            }
        }

        Browsing::configure($workerBrowser, $workingDirectory);
        Architecture::configure($configuration->source, $workingDirectory);
        Expectation::configure($configuration->quirks);

        // Coverage in a worker (D-041): collect exactly like the
        // in-process path and leave one artifact file where the
        // manifest points; the supervisor side merges.
        $collector = null;

        if ($manifest->coverageArtifact !== null) {
            $driver = DriverFactory::detect($manifest->coverageBranch, $manifest->pathCoverage);

            // The parent already detected a driver; a worker that cannot
            // must not run the tests and write no artifact — the merge
            // would see fewer files and the coverage floor would judge a
            // fraction of the suite as though it were all of it.
            if (is_string($driver)) {
                fwrite(STDERR, 'Coverage: ' . $driver . PHP_EOL);

                return 2;
            }

            $scope = $postRun->coverageScope($configuration, $workingDirectory, $manifest->overrides->coverageFilter);

            if ($scope === []) {
                fwrite(STDERR, 'Coverage: the configured source scope is empty; this worker cannot collect.' . PHP_EOL);

                return 2;
            }

            $collector = new CoverageCollector($driver, $scope, $postRun->testScope($configuration, $workingDirectory));
        }

        // Buffer user echoes away from the protocol stream; the
        // NdjsonWriter writes to the STDERR resource, which bypasses
        // PHP output buffering.
        ob_start();

        // Around-test extensions (D-172) ride the configuration file
        // this worker re-loads, so their instances exist here as they
        // do in the parent — every test this worker runs is wrapped in
        // its own process, which is the point. The parent's
        // --no-extensions travels the manifest so a parallel run stays
        // its sequential twin; CLI --extension registrations stay
        // parent-side (D-078).
        $around = array_values(array_filter(
            $manifest->noExtensions ? [] : $configuration->extensions,
            static fn(Extension $extension): bool => $extension instanceof AroundEachTest,
        ));

        // #[Depends] across the boundary: what an earlier unit produced
        // arrives here, and what a later unit needs goes back out the
        // same way the coverage artifact does.
        $dependencyValues = new DependencyValues($manifest->dependencyValues, $manifest->provideValues);

        try {
            (new TestRunner($emitter, $runnerOptions, coverage: $collector, dependencies: $dependencyValues, aroundEachTest: $around))->run($groups);
        } finally {
            ob_end_clean();
        }

        if ($collector instanceof CoverageCollector) {
            if (!AtomicFile::write($manifest->coverageArtifact, $collector->data()->toJson())) {
                fwrite(STDERR, sprintf('Coverage: cannot write %s.', $manifest->coverageArtifact) . PHP_EOL);

                return 2;
            }
        }

        if ($manifest->dependencyArtifact !== null) {
            file_put_contents($manifest->dependencyArtifact, json_encode($dependencyValues->provided(), JSON_THROW_ON_ERROR));
        }

        return 0;
    }

    /**
     * All three channels frameworks read env from.
     *
     * @param non-empty-string $name
     */
    private function exportEnv(string $name, string $value): void
    {
        ProcessSetup::exportEnv($name, $value);
    }

    /**
     * The test ids this run selects, from --run-test-id and from the file
     * --test-id-filter-file names. Null when neither was given, which is
     * how the selection tells "no id filter" from "an id filter that
     * matched nothing".
     *
     *
     * @return list<non-empty-string>|non-empty-string|null the ids, null for no selection, or an error message
     */
    private function idSelection(CliOptions $options, WorkingDirectory $workingDirectory): array|string|null
    {
        $ids = $options->runTestIds;

        if ($options->testIdFilterFile !== null) {
            $lines = $this->linesOf($options->testIdFilterFile, $workingDirectory);

            if (is_string($lines)) {
                return $lines;
            }

            $ids = [...$ids, ...$lines];
        }

        return $ids === [] ? null : $ids;
    }

    /**
     * The test files this run selects, from --test-files-file. Paths are
     * resolved against the working directory and compared as the ids
     * carry them, so a listing file can be written either way.
     *
     *
     * @return list<non-empty-string>|non-empty-string|null the files, null for no selection, or an error message
     */
    private function fileSelection(CliOptions $options, WorkingDirectory $workingDirectory): array|string|null
    {
        if ($options->testFilesFile === null) {
            return null;
        }

        $lines = $this->linesOf($options->testFilesFile, $workingDirectory);

        if (is_string($lines)) {
            return $lines;
        }

        // Ids carry the path as discovery found it, which is relative to
        // the working directory. A listing file written with absolute
        // paths is the same selection, so both spellings are accepted and
        // the absolute one is folded back to the relative form.
        $prefix = rtrim($workingDirectory->path, '/') . '/';
        $files  = [];

        foreach ($lines as $line) {
            $relative = str_starts_with($line, $prefix) ? substr($line, strlen($prefix)) : $line;

            if ($relative !== '') {
                $files[] = $relative;
            }
        }

        return $files === [] ? null : $files;
    }

    /**
     * The non-empty, non-comment lines of a listing file.
     *
     * @param non-empty-string $path
     *
     * @return list<non-empty-string>|non-empty-string the lines, or an error message
     */
    private function linesOf(string $path, WorkingDirectory $workingDirectory): array|string
    {
        $absolute = $workingDirectory->absolute($path);

        if (!is_file($absolute)) {
            return sprintf('The listing file "%s" does not exist.', $path);
        }

        $lines = file($absolute, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        if ($lines === false) {
            return sprintf('The listing file "%s" could not be read.', $path);
        }

        $entries = [];

        foreach ($lines as $line) {
            $line = trim($line);

            if ($line !== '' && !str_starts_with($line, '#')) {
                $entries[] = $line;
            }
        }

        return $entries;
    }

    /**
     * The run's records with each test's declared size attached, which
     * only the discovered metadata knows. A test declaring none says
     * "unknown", the word the incumbent uses for the same case.
     *
     * @param list<array{id: string, status: string, time: float}> $records
     * @param list<TestGroup>                                      $groups
     *
     * @return list<array{id: string, status: string, time: float, size: string}>
     */
    private function sizedRecords(array $records, array $groups): array
    {
        $sizes = [];

        foreach ($groups as $group) {
            foreach ($group->tests as $test) {
                $sizes[$test->id->toString()] = match (true) {
                    $test->metadata->has(Small::class)  => 'small',
                    $test->metadata->has(Medium::class) => 'medium',
                    $test->metadata->has(Large::class)  => 'large',
                    default                             => 'unknown',
                };
            }
        }

        $sized = [];

        foreach ($records as $record) {
            $sized[] = $record + ['size' => $sizes[$record['id']] ?? 'unknown'];
        }

        return $sized;
    }

    /**
     * The listing family: what the suite contains, after selection,
     * instead of what it does. The XML form is the spec's machine shape
     * for the same list, emitted directly rather than through the
     * reporting layer — it describes the plan, not a run.
     *
     * ✓ The plain listings are PHPUnit 13.4.3's: a heading, singular for one
     * entry or none (the files' always plural), each data set named, each
     * group and suite with its count, an empty suite left out, a test in no
     * group in `default`, and files by absolute path.
     *
     * @param non-empty-string $what
     * @param list<TestGroup>  $groups
     */
    private function printListing(string $what, array $groups, Configuration $configuration, WorkingDirectory $workingDirectory): void
    {
        $counted = static fn(int $count): string => sprintf('%d test%s', $count, $count === 1 ? '' : 's');

        if ($what === 'suites') {
            $counts = [];

            foreach ($configuration->testSuites as $suite) {
                $count = 0;

                foreach ($groups as $group) {
                    foreach ($group->tests as $test) {
                        $count += $this->inSuite($test->id->file, $suite, $workingDirectory) ? 1 : 0;
                    }
                }

                if ($count > 0) {
                    $counts[$suite->name] = $count;
                }
            }

            print (count($counts) > 1 ? 'Available test suites:' : 'Available test suite:') . PHP_EOL;

            foreach ($counts as $name => $count) {
                print ' - ' . $name . ' (' . $counted($count) . ')' . PHP_EOL;
            }

            foreach ($configuration->vitest as $suite) {
                print ' - ' . $suite->name . ' (JavaScript, ' . $suite->directory . ')' . PHP_EOL;
            }

            foreach ($configuration->typeTests as $suite) {
                print ' - ' . $suite->name . ' (type tests, ' . $suite->directory . ')' . PHP_EOL;
            }

            return;
        }

        if ($what === 'groups') {
            $counts = [];

            foreach ($groups as $group) {
                foreach ($group->tests as $test) {
                    $names = [];

                    foreach ($test->metadata->ofType(Group::class) as $membership) {
                        $names[$membership->name] = true;
                    }

                    foreach ($names === [] ? ['default'] : array_keys($names) as $name) {
                        $counts[$name] = ($counts[$name] ?? 0) + 1;
                    }
                }
            }

            ksort($counts);

            print (count($counts) > 1 ? 'Available test groups:' : 'Available test group:') . PHP_EOL;

            foreach ($counts as $name => $count) {
                print ' - ' . $name . ' (' . $counted($count) . ')' . PHP_EOL;
            }

            return;
        }

        if ($what === 'test-files') {
            $files = [];

            foreach ($groups as $group) {
                foreach ($group->tests as $test) {
                    $files[$test->id->file] = true;
                }
            }

            $files = array_keys($files);
            sort($files);

            print 'Available test files:' . PHP_EOL;

            foreach ($files as $file) {
                print ' - ' . $workingDirectory->absolute($file) . PHP_EOL;
            }

            return;
        }

        if ($what === 'tests-xml') {
            print '<?xml version="1.0" encoding="UTF-8"?>' . PHP_EOL;
            print '<tests>' . PHP_EOL;

            foreach ($groups as $group) {
                foreach ($group->tests as $test) {
                    printf(
                        '  <test id="%s" file="%s" name="%s"/>' . PHP_EOL,
                        htmlspecialchars($test->id->toString(), ENT_XML1 | ENT_QUOTES),
                        htmlspecialchars($test->id->file, ENT_XML1 | ENT_QUOTES),
                        htmlspecialchars($test->id->name, ENT_XML1 | ENT_QUOTES),
                    );
                }
            }

            print '</tests>' . PHP_EOL;

            return;
        }

        // For an editor (D-201): every selected test with where it is
        // declared, one versioned document. As on the event stream (D-009),
        // a field with no value is omitted, never null.
        if ($what === 'tests-json') {
            $tests = [];

            foreach ($groups as $group) {
                foreach ($group->tests as $test) {
                    $tests[] = [
                        'id'   => $test->id->toString(),
                        'file' => $test->id->file,
                        'name' => $test->id->name,
                        ...($test->id->anchor === null ? [] : ['anchor' => $test->id->anchor]),
                        ...($test->id->dataset === null ? [] : ['dataset' => $test->id->dataset]),
                        ...($test->line === null ? [] : ['line' => $test->line]),
                    ];
                }
            }

            print json_encode(['version' => 1, 'tests' => $tests], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . PHP_EOL;

            return;
        }

        // tests and test-ids: the same list, named for a human or for a
        // --run-test-id round trip.
        if ($what === 'tests') {
            $total = 0;

            foreach ($groups as $group) {
                $total += count($group->tests);
            }

            print ($total > 1 ? 'Available tests:' : 'Available test:') . PHP_EOL;
        }

        foreach ($groups as $group) {
            foreach ($group->tests as $test) {
                print $what === 'test-ids'
                    ? $test->id->toString() . PHP_EOL
                    : ' - ' . $group->name . ($test->id->anchor === null ? '' : '#' . $test->id->anchor) . '::' . $test->id->name . $this->dataSetSuffix($test->id->dataset) . PHP_EOL;
            }
        }
    }

    /** A data set as PHPUnit's listing writes it: `#0` by number, `"name"` by name. */
    private function dataSetSuffix(?string $dataset): string
    {
        if ($dataset === null) {
            return '';
        }

        return ctype_digit($dataset) ? '#' . $dataset : '"' . $dataset . '"';
    }

    /** Whether a test file, project-relative, is one the suite selects. */
    private function inSuite(string $file, TestSuite $suite, WorkingDirectory $workingDirectory): bool
    {
        $absolute = $workingDirectory->absolute($file);

        foreach ($suite->files as $selected) {
            if ($workingDirectory->absolute($selected) === $absolute) {
                return true;
            }
        }

        foreach ($suite->directories as $directory) {
            if (str_starts_with($absolute, rtrim($workingDirectory->absolute($directory), '/') . '/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Instantiates the classes named by --extension. They take no
     * constructor arguments: a plugin that needs configuring is registered
     * with it in `crucible.php`, where the values have types.
     *
     * @return list<Extension>|non-empty-string the extensions, or an error message
     */
    private function extensionsFromCli(CliOptions $options): array|string
    {
        $extensions = [];

        foreach ($options->extensionClasses as $class) {
            if (!class_exists($class)) {
                return sprintf('Extension class "%s" does not exist.', $class);
            }

            $extension = new $class();

            if (!$extension instanceof Extension) {
                return sprintf('Extension class "%s" does not implement %s.', $class, Extension::class);
            }

            $extensions[] = $extension;
        }

        return $extensions;
    }

    /**
     * The configuration values this command line overrides, gathered once
     * so the parent, the workers, and the runner all resolve them the
     * same way (D-019: the spec's spellings win over the file, and a
     * parallel run must behave like its sequential twin).
     *
     */
    /**
     * Keep only the tests whose most recent recorded outcome was a
     * failure or an error. A cache with no failed test in the selection
     * means there is nothing to narrow (Vitest's own --last-failed runs
     * everything in that case), so the selection is returned unchanged.
     *
     * @param list<TestGroup> $groups
     *
     * @return list<TestGroup>
     */
    private function lastFailedGroups(array $groups, ResultCache $cache): array
    {
        $kept  = [];
        $found = false;

        foreach ($groups as $group) {
            $tests = [];

            foreach ($group->tests as $test) {
                $outcomes = $cache->outcomes($test->id->toString());
                $last     = $outcomes[0] ?? null;

                if ($last === Outcome::Failed || $last === Outcome::Errored) {
                    $tests[] = $test;
                    $found   = true;
                }
            }

            if ($tests !== []) {
                $kept[] = new TestGroup($group->name, $tests, $group->beforeAll, $group->afterAll);
            }
        }

        if (!$found) {
            CliOutput::line('No failed tests in the last recorded run; running the full selection.');

            return $groups;
        }

        return $kept;
    }

    private function overrides(CliOptions $options, WorkingDirectory $workingDirectory): Overrides
    {
        // Which baseline this run reads, and whether it reads one at all.
        // --generate-baseline is a *generate*: the run must see every
        // deprecation, so it reads nothing and writes fresh, where
        // --update-deprecations-baseline merges into the one it read.
        $baseline = $options->useBaseline ?? $options->generateBaseline;

        return new Overrides(
            bootstrap: $options->bootstrap,
            backupGlobals: $options->backupGlobals,
            backupStaticProperties: $options->backupStaticProperties,
            beStrictAboutChangesToGlobalState: $options->strictGlobalState,
            requireCoverageMetadata: $options->requireCoverageMetadata,
            reportUselessTests: $options->reportUselessTests ? null : false,
            diffContext: $options->diffContext,
            baselineFile: $baseline === null
                ? null
                : $workingDirectory->absolute($baseline),
            ignoreBaseline: $options->ignoreBaseline || $options->generateBaseline !== null
                ? true
                : null,
            resolveDependencies: $options->resolveDependencies,
            coverageTargeting: $options->disableCoverageTargeting ? false : null,
            coverageFilter: $options->coverageFilter,
            repeat: $options->repeat,
            disallowTestOutput: $options->disallowTestOutput ? true : null,
            enforceTimeLimit: $options->enforceTimeLimit ? true : null,
            defaultTimeLimit: $options->defaultTimeLimit,
        );
    }

    /**
     * @param list<non-empty-string> $includePaths the spec's --include-path
     */
    private function applyPhpSettings(Configuration $configuration, WorkingDirectory $workingDirectory, Overrides $overrides = new Overrides(), array $includePaths = []): void
    {
        ProcessSetup::phpSettings($configuration, $workingDirectory, $overrides, $includePaths);
    }
}
