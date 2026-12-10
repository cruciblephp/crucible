<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

/*
 * What the comparison probes share once they know what to run: the two
 * commands of a document format, and the reading of what each engine
 * emitted against what the probe records, in both directions. A probe
 * requires drift.php before this file.
 */

/**
 * The oracle's and Crucible's commands for one document format, each
 * writing `$spec['option']` to its file. A coverage format scopes the
 * oracle's coverage to the fixture, as the probe's configuration scopes
 * Crucible's.
 *
 * @param array{option: string, coverage: bool} $spec
 *
 * @return array{list<string>, list<string>} the oracle's command, then Crucible's
 */
function format_commands(string $root, string $scratch, string $fixture, array $spec, string $oracleOut, string $ourOut): array
{
    $oracle = ['php', '-d', 'xdebug.mode=coverage', $root . '/conformance/phpunit-oracle.php', $spec['option'], $oracleOut];
    $ours   = ['php', '-d', 'xdebug.mode=coverage', $root . '/crucible', '--configuration', $scratch . '/crucible.php', $spec['option'], $ourOut];

    if ($spec['coverage']) {
        $oracle[] = '--coverage-filter';
        $oracle[] = $fixture . '/tests';
    }

    $oracle[] = $fixture . '/tests';

    return [$oracle, $ours];
}

/**
 * Prints what only the oracle emits and what only Crucible emits, each
 * against the entries the probe records for that direction, and returns 1
 * when either drifted, otherwise 0.
 *
 * @param list<string>          $oracle
 * @param list<string>          $crucible
 * @param array<string, string> $oracleOnly   recorded: the oracle emits it, Crucible does not
 * @param array<string, string> $crucibleOnly recorded: Crucible emits it, the oracle does not
 * @param non-empty-string      $noun         what the entries are, for each report's header
 * @param non-empty-string      $hint         what to do about an entry nobody recorded
 */
function drift_both_ways(array $oracle, array $crucible, array $oracleOnly, array $crucibleOnly, string $noun, string $hint, string $indent = ''): int
{
    $status = 0;

    foreach ([
        ['the oracle emits, Crucible does not', \array_values(\array_diff($oracle, $crucible)), $oracleOnly],
        ['Crucible emits, the oracle does not', \array_values(\array_diff($crucible, $oracle)), $crucibleOnly],
    ] as [$label, $found, $recorded]) {
        $drift = \Drift::between($found, $recorded);

        if (!$drift->clean()) {
            $status = 1;
        }

        echo $indent, $label, ': ', $drift->report($noun, $hint), "\n";
    }

    return $status;
}
