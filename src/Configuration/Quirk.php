<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Configuration;

/**
 * The name that restores one incumbent bug Crucible refuses to match.
 *
 * Three words, each with one meaning:
 *
 * - **A bug** is an incumbent giving a false answer, shown by evidence
 *   from outside both engines: PHP itself, or the incumbent contradicting
 *   itself. Crucible refuses to match a bug. It answers correctly by
 *   default, because a copied defect becomes the specification and every
 *   later reader has to guess whether it was meant.
 * - **A quirk** is the case below that brings one bug back, for a suite
 *   being ported that already asserts it, where the failure is noise
 *   rather than a finding. Every case says which bug it restores and why
 *   Crucible refuses to match it by default. A bug with no case would be
 *   a correction nobody can opt out of: a fork, not a fix.
 * - **Neither** is a difference that is not a false answer: an incumbent
 *   narrower than Crucible, or spelling or ordering its output its own
 *   way. Crucible matches it and keeps no case for it (DESIGN.md D-104,
 *   D-105, D-110).
 *
 * Each is opted into **individually**, never as a mode. A single
 * "compatibility" switch becomes a bucket whose contents nobody can
 * audit, and turning it on to silence one failure silently accepts
 * every other bug in it. One name per quirk keeps the trade visible at
 * the point it is made.
 *
 * The name does three jobs at once, so there is nothing to keep in
 * sync: it is the value written in `crucible.php`, the heading the
 * documentation uses, and the key the runtime reads.
 *
 * Two names were REMOVED rather than deprecated: `quirk_falsy_slug` and
 * `quirk_falsy_hostname`. They were never incumbent bugs. `toBeSlug`
 * reduces its subject and asks whether the result is empty, and
 * `empty('0')` is true in PHP, so `'0'` failed there for exactly the
 * reason `'!!!'` and `'---'` do; `toBeHostname` is the same shape over
 * `filter_var()`'s valid-but-falsy return. Crucible disagreed only
 * because those two matchers spelled the predicate out by hand where
 * `IsEmpty` already existed. Composing the primitive made the
 * incumbent's answer fall out and left both quirks bridging nothing, so
 * keeping them would have shipped config values that silently do
 * nothing -- worse than removing them. See DESIGN.md D-109.
 */
enum Quirk: string
{
    /**
     * `toThrow()` reads an interface name as a message fragment, as Pest
     * does. ✓ Measured on Pest 4.7.8 with an InvalidArgumentException
     * thrown: `toThrow(InvalidArgumentException::class)` passes and so
     * does `not->toThrow(Throwable::class)`, which cannot both hold, since
     * PHP's `instanceof` makes every InvalidArgumentException a Throwable.
     * ✓ Re-measured on Pest 5.3.7 (2026-11-21): still present, so the
     * quirk stays. By default Crucible matches an interface as a type, in
     * the string form and the closure form alike. D-143.
     *
     * Why Crucible refuses to match: matched, `not->toThrow(Throwable::class)`
     * passes after an exception was thrown, so a test that should fail
     * goes green.
     */
    case ThrowInterfaceAsMessage = 'quirk_throw_interface_as_message';

    // One case, and outside the matcher grid on purpose.
    //
    // Over 3,344 grid cells, 44 matchers and 76 corpus values, in both
    // forms, Crucible answers exactly as Pest 5.1.1 does. There is no
    // incumbent bug it declines to reproduce, so there is nothing to opt
    // back into. compare.php re-proves that every run and fails the
    // moment a cell moves.
    //
    // The mechanism stays because the bar it enforces is the valuable
    // part: any future divergence must NAME the quirk that restores the
    // incumbent, and the probe checks that the quirk actually does. A
    // correction nobody can opt out of is a fork, not a fix.
    //
    // Three cases were removed rather than deprecated. FalsySlug and
    // FalsyHostname were never incumbent bugs -- they were artifacts of
    // Crucible hand-writing a predicate where IsEmpty already existed
    // (D-109). StringifiedSubject was real but gated the wrong way: it
    // left a migrated Pest suite FAILING on `expect([])->toBeAlpha()`
    // until someone opted in, which is the D-004 violation the rule
    // exists to prevent. Casting by default is fidelity; the broader
    // reading belongs to the crucible dialect, once that has a seam.
}
