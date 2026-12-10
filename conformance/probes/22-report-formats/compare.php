<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

/*
 * Runs both engines over one fixture, once per format, and compares the
 * vocabularies against what probe.php records. See probe.php for why
 * shape rather than values, and for each recorded divergence's reason.
 */

require __DIR__ . '/probe.php';
require __DIR__ . '/../20-cli-surface/probe.php';
require __DIR__ . '/../../drift.php';
require __DIR__ . '/../../skips.php';
require __DIR__ . '/../../compare.php';
require_once __DIR__ . '/../../scratch.php';

$root = \dirname(__DIR__, 3);

\skip_without_phpunit_oracle($root);
\skip_without_coverage();

$fixture = $root . '/conformance/fixtures/01-outcomes';
$scratch = \sys_get_temp_dir() . '/crucible-report-formats-' . \getmypid();

\mkdir($scratch, 0o777, true);
\register_shutdown_function(\remove_tree(...), $scratch);

// One configuration, scoped to the fixture so the two reports describe
// the same files.
\file_put_contents($scratch . '/crucible.php', \sprintf(
    "<?php\ndeclare(strict_types=1);\nuse LucianoPereira\\Crucible\\Configuration\\Crucible;\nreturn Crucible::configure()\n    ->bootstrap('%s')\n    ->source(include: ['%s'])\n    ->testSuite('probe', '%s');\n",
    $root . '/src/Compat/phpunit-aliases.php',
    $fixture . '/tests',
    $fixture . '/tests',
));

$status = 0;

foreach (FORMATS as $format => $spec) {
    $oracleOut = $scratch . '/oracle-' . $format . '.xml';
    $ourOut    = $scratch . '/crucible-' . $format . '.xml';

    [$oracleCommand, $ourCommand] = \format_commands($root, $scratch, $fixture, $spec, $oracleOut, $ourOut);

    \capture($oracleCommand, $scratch);
    \capture($ourCommand, $scratch);

    $oracle   = \vocabulary($oracleOut);
    $crucible = \vocabulary($ourOut);

    if ($oracle === [] || $crucible === []) {
        \printf(
            "%-11s NOTHING TO COMPARE — oracle %d shapes, crucible %d shapes\n",
            $format,
            \count($oracle),
            \count($crucible),
        );

        $status = 2;

        continue;
    }

    $shared = \array_values(\array_intersect($oracle, $crucible));

    \printf("%-11s %d of the oracle's %d shapes\n", $format, \count($shared), \count($oracle));

    if (\drift_both_ways($oracle, $crucible, ORACLE_ONLY[$format], CRUCIBLE_ONLY[$format], 'shapes', 'a shape nobody explained', '  ') !== 0) {
        $status = 1;
    }
}

exit($status);
