<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

/*
 * Why a comparison probe cannot run on this machine. A missing oracle or a
 * PHP without coverage is a fact about the machine, not a drift between the
 * engines, so the probe skips with exit 0 and names what is missing.
 */

/**
 * Ends the probe when the PHPUnit oracle is not installed.
 */
function skip_without_phpunit_oracle(string $root): void
{
    /** @var array<string, array{probe: string, install: non-empty-string}> $oracles */
    $oracles = require $root . '/conformance/oracles-registry.php';

    if (!\file_exists($root . '/' . $oracles['phpunit-main']['probe'])) {
        echo 'SKIPPED   the phpunit oracle is not installed: ', $oracles['phpunit-main']['install'], "\n";

        exit(0);
    }
}

/**
 * Ends the probe when xdebug is not collecting coverage.
 */
function skip_without_coverage(): void
{
    if (!\str_contains((string) \ini_get('xdebug.mode'), 'coverage')) {
        echo "SKIPPED   xdebug is not in coverage mode — run with -d xdebug.mode=coverage\n";

        exit(0);
    }
}
