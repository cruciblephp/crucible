<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

/*
 * The canary (D-209): whether Crucible still tells a passing test from a
 * failing one, checked in plain PHP before the self-hosted suite runs.
 *
 * Crucible's suite runs on Crucible, so a break in how outcomes are reported
 * at all (an assertion that always passes, a thrown error read as a pass, an
 * exit code that is always 0) turns the suite green with it. Conformance
 * catches that against PHPUnit, but only where the oracle is installed. This
 * needs no oracle: it runs Crucible on conformance/canary, whose tests have
 * known outcomes, and compares the exit code and every test's outcome from
 * the event stream with what is known.
 */

require __DIR__ . '/process.php';
require_once __DIR__ . '/scratch.php';

$root = \dirname(__DIR__);

/**
 * Every test's outcome from Crucible's NDJSON event stream, by test name. An event without a
 * string id and outcome reports nothing, so its test reads as not reported.
 *
 * @return array<string, string>
 */
function canary_outcomes(string $eventsFile): array
{
    $outcomes = [];

    foreach (\explode("\n", (string) @\file_get_contents($eventsFile)) as $line) {
        $event = $line !== '' ? \json_decode($line, true) : null;

        if (!\is_array($event) || ($event['event'] ?? '') !== 'test:finish') {
            continue;
        }

        $id      = $event['id'] ?? null;
        $outcome = $event['outcome'] ?? null;

        if (\is_string($id) && \is_string($outcome)) {
            $outcomes[\explode('::', $id, 2)[1] ?? $id] = $outcome;
        }
    }

    \ksort($outcomes);

    return $outcomes;
}

/**
 * Runs Crucible on the canary fixture and lists every difference from what is known.
 *
 * @param list<string>          $arguments
 * @param array<string, string> $expected  every test's outcome, by method name
 *
 * @return list<string>
 */
function canary_check(string $root, string $label, array $arguments, int $exitCode, array $expected): array
{
    $tmp = \sys_get_temp_dir() . '/crucible-canary-' . \uniqid();
    \mkdir($tmp, 0o777, true);

    \file_put_contents($tmp . '/crucible-config.php', \sprintf(
        "<?php\ndeclare(strict_types=1);\nuse LucianoPereira\\Crucible\\Configuration\\Crucible;\nreturn Crucible::configure()\n    ->testSuite('canary', '%s');\n",
        __DIR__ . '/canary/tests',
    ));

    [$exit, $stdout, $stderr] = \run_process(
        [PHP_BINARY, $root . '/crucible', '--configuration', $tmp . '/crucible-config.php', '--log-events-json', $tmp . '/events.ndjson', ...$arguments],
        $tmp,
    );

    $actual = \canary_outcomes($tmp . '/events.ndjson');
    \ksort($expected);
    \remove_tree($tmp);

    $problems = [];

    if ($exit !== $exitCode) {
        $problems[] = \sprintf('%s: exit code %d, expected %d', $label, $exit, $exitCode);
    }

    foreach (\array_unique([...\array_keys($expected), ...\array_keys($actual)]) as $test) {
        $want = $expected[$test] ?? '(not run)';
        $got  = $actual[$test] ?? '(not reported)';

        if ($want !== $got) {
            $problems[] = \sprintf('%s: %s is %s, expected %s', $label, $test, $got, $want);
        }
    }

    if ($problems !== [] && \trim($stdout . $stderr) !== '') {
        $problems[] = $label . ": Crucible's output:\n" . \trim($stdout . $stderr);
    }

    return $problems;
}

$problems = [
    // An error outranks a failure in the exit code: 2.
    ...\canary_check($root, 'every test', [], 2, [
        'it passes'                                           => 'pass',
        'it fails on an assertion'                            => 'fail',
        'it errors on an exception nobody expected'           => 'error',
        'it fails when an expected exception is never thrown' => 'fail',
        'it passes in a second file'                          => 'pass',
    ]),
    ...\canary_check($root, 'the passing test alone', ['--filter', 'it passes$'], 0, [
        'it passes' => 'pass',
    ]),
];

if ($problems === []) {
    echo "Canary: Crucible tells passing tests from failing ones.\n";

    exit(0);
}

echo \implode("\n", $problems), "\n\nCanary failed: Crucible no longer reports test outcomes correctly.\n";

exit(1);
