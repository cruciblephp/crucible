<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

/*
 * Analysis-time mirror of the runtime coexistence policy (D-019):
 * PHPStan executes bootstrapFiles, so the same aliases that make a
 * PHPUnit-shaped suite run on Crucible also make it analyzable — the
 * class_alias calls register with PHPStan's reflection.
 *
 * FINDING (D-049): the runtime policy check (Composer's
 * InstalledVersions) is meaningless here — inside phpstan.phar it
 * answers for the phar's own bundled vendor tree and reports
 * phpunit/phpunit installed. At analysis time the only trustworthy
 * signal is loadability: if the real PHPUnit is autoloadable from
 * the analyzed project, aliasing would collide, so we never do it;
 * if it is not, this process is Crucible's drop-in world.
 */

/*
 * D-206: PHPStan cannot run crucible.php, but every run writes what it
 * declares to `.crucible.cache/declared-names.json` (D-205). With that file,
 * a name is aliased only when declared, so analysis fails where the run
 * would. Without it, no run has said what is declared, and the loadability
 * rule above stands alone, as before.
 */

use LucianoPereira\Crucible\Compat\MockeryCompatibility;
use LucianoPereira\Crucible\Compat\PhpUnitCompatibility;

$crucibleDeclared = (static function (): ?array {
    $cwd  = \getcwd();
    $file = ($cwd === false ? '.' : $cwd) . '/.crucible.cache/declared-names.json';

    if (!\is_file($file)) {
        return null;
    }

    $decoded = \json_decode((string) \file_get_contents($file), true);

    return \is_array($decoded) && ($decoded['version'] ?? null) === 1 && \is_array($decoded['declared'] ?? null)
        ? $decoded['declared']
        : null;
})();

if (($crucibleDeclared === null || \in_array('phpunit', $crucibleDeclared, true)) && !\class_exists(\PHPUnit\Framework\TestCase::class)) {
    PhpUnitCompatibility::load();
}

// Same loadability rule for the Mockery names (D-060): alias for
// analysis exactly when the real mockery/mockery is not autoloadable.
if (($crucibleDeclared === null || \in_array('mockery', $crucibleDeclared, true)) && !\class_exists(\Mockery::class)) {
    MockeryCompatibility::load();
}

unset($crucibleDeclared);
