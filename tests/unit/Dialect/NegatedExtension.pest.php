<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

/*
 * Negated extension
 *
 * A matcher added with `extend()` runs through `__call`. Negated, it runs in its positive form and
 * passes only when that form fails, as Pest 5.4.0's `OppositeExpectation::__call` does (D-220). It ran
 * un-negated, so `->not` was dropped: `expect('served')->not->toBeServed()` passed while `toBeServed`
 * held. Every verdict below was measured by executing Pest 5.4.0 before it was written here.
 */

use LucianoPereira\Crucible\Assert\AssertionFailedError;
use LucianoPereira\Crucible\Dialect\Pest\Expectation;

\expect()->extend('toBeServedByNegation', function (): void {
    \expect($this->value)->toBe('served');
});

\expect()->extend('toBeServedByChain', fn(): Expectation => $this->toBe('served'));

\expect()->extend('toBeLongerThan', function (int $length): void {
    \expect(\strlen(\is_string($this->value) ? $this->value : ''))->toBeGreaterThan($length);
});

// A negated extension whose positive form holds fails, in Pest's words.

\it('fails a negated extension whose positive form holds', function (): void {
    \expect(fn() => (new Expectation('served'))->not->toBeServedByNegation())
        ->toThrow(AssertionFailedError::class, "Expecting 'served' not to be served by negation .");
});

// One whose positive form fails passes, and so does the chained spelling, which asserts on `$this`.

\it('passes a negated extension whose positive form fails, in both spellings', function (): void {
    \expect('other')->not->toBeServedByNegation();
    \expect('other')->not->toBeServedByChain();
    \expect(fn() => (new Expectation('served'))->not->toBeServedByChain())
        ->toThrow(AssertionFailedError::class, "Expecting 'served' not to be served by chain .");
});

// The arguments are exported into the failure as for any matcher, and the negation covers exactly one
// matcher: the next one runs positive.

\it('names the arguments and negates only the next matcher', function (): void {
    \expect(fn() => (new Expectation('abcdef'))->not->toBeLongerThan(3))
        ->toThrow(AssertionFailedError::class, "Expecting 'abcdef' not to be longer than 3.");
    \expect('abc')->not->toBeLongerThan(3)->toBeLongerThan(2);
});
