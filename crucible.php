<?php

declare(strict_types=1);
/*
 * Crucible's own test suite runs on Crucible (self-hosting since Phase 4).
 */

use LucianoPereira\Crucible\Configuration\Crucible;

return Crucible::configure()
    ->bootstrap('vendor/autoload.php')
    ->testSuite('unit', 'tests/unit')
    // The documented examples are executable: they run in the ordinary
    // suite, so every example in MANUAL.md is proven rather than asserted.
    ->testSuite('examples', 'examples')
    // The type-test example runs too, through PHPStan (D-130).
    ->typeTests('examples/07-type-tests')
    ->source(include: ['src'])
    // The browser tier, pointed at the gitignored oracle install, or at the
    // install CRUCIBLE_PLAYWRIGHT_ROOT names (ORACLES.md), as every browser
    // test's own helper reads it; tests that visit() skip themselves when
    // neither is there.
    ->browser(playwrightRoot: \is_string(\getenv('CRUCIBLE_PLAYWRIGHT_ROOT')) && \getenv('CRUCIBLE_PLAYWRIGHT_ROOT') !== ''
        ? \getenv('CRUCIBLE_PLAYWRIGHT_ROOT')
        : __DIR__ . '/browser-oracle');
