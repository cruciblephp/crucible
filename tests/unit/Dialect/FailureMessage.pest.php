<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

/*
 * Failure message
 *
 * Pest's matchers take a last `string $message`, shown above the failure (D-221). Crucible's took
 * none, so PHP dropped it: `->toBe(2, 'MESSAGE')` failed without it. Every verdict below was measured
 * by executing Pest 5.4.0 before it was written here.
 */

use LucianoPereira\Crucible\Assert\AssertionFailedError;
use LucianoPereira\Crucible\Dialect\Pest\Expectation;

function failureOf(Closure $run): string
{
    try {
        $run();
    } catch (AssertionFailedError $failure) {
        return $failure->getMessage();
    }

    throw new LogicException('The expectation passed.');
}

// The message comes first, on its own line, as Pest writes it.

\it('shows a matcher its message', function (): void {
    \expect(\failureOf(fn() => (new Expectation(1))->toBe(2, 'MSG2')))
        ->toBe("MSG2\nFailed asserting that 1 is identical to 2.");
    \expect(\failureOf(fn() => (new Expectation(1))->toEqual(2, 'MSG3')))
        ->toStartWith("MSG3\n");
    \expect(\failureOf(fn() => (new Expectation(null))->toBeTrue('MSG5')))
        ->toStartWith("MSG5\n");
    \expect(\failureOf(fn() => (new Expectation('/no/such/dir'))->toBeReadableDirectory('MSG6')))
        ->toStartWith("MSG6\n");
});

// A negated matcher whose positive form held is worded by Pest itself, the message among the
// arguments it exports.

\it('exports the message into a negated failure, as Pest does', function (): void {
    \expect(\failureOf(fn() => (new Expectation(1))->not->toBe(1, 'MSG4')))
        ->toBe("Expecting 1 not to be 1 'MSG4'.");
});

// `toHaveKey()` and `toHaveProperty()` tell an omitted value from a given one, so a call that names
// only the message still checks only the key.

\it('checks only the key when the message is named and the value is not', function (): void {
    \expect(['a' => 1])->toHaveKey('a', message: 'MSG7');
    \expect(\failureOf(fn() => (new Expectation(['a' => 1]))->toHaveKey('b', message: 'MSG7')))
        ->toStartWith("MSG7\n");
    \expect(\failureOf(fn() => (new Expectation(['a' => 1]))->toHaveKey('a', 2, 'MSG8')))
        ->toStartWith("MSG8\n");
    \expect((object) ['p' => null])->toHaveProperty('p', message: 'MSG9');
    \expect(\failureOf(fn() => (new Expectation((object) ['p' => 1]))->toHaveProperty('p', 2, 'MSG9')))
        ->toStartWith("MSG9\n");
});

// `toThrow()` takes Pest's names: the second argument is the exception's message, the third the
// test's.

\it('shows toThrow its message, after the exception message', function (): void {
    \expect(\failureOf(fn() => (new Expectation(fn() => null))->toThrow(RuntimeException::class, message: 'MSG10')))
        ->toBe("MSG10\nException [RuntimeException] not thrown.");
    \expect(\failureOf(fn() => (new Expectation(fn() => throw new RuntimeException('other')))->toThrow(RuntimeException::class, 'wanted', 'MSG11')))
        ->toStartWith("MSG11\n");
    \expect(fn() => throw new RuntimeException('wanted'))->toThrow(RuntimeException::class, exceptionMessage: 'wanted');
});

// Pest's `expect()` takes one argument, so it drops `expect($v, 'm')`'s message. Crucible shows it on
// any failure of a matcher on that value not given its own, and on the members read from it.

\it('shows the message expect() was given when the matcher has none', function (): void {
    \expect(\failureOf(fn() => \expect(1, 'MESSAGE')->toBe(2)))
        ->toBe("MESSAGE\nFailed asserting that 1 is identical to 2.");
    \expect(\failureOf(fn() => \expect(1, 'MESSAGE')->toBe(2, 'OWN')))
        ->toStartWith("OWN\n");
    \expect(\failureOf(fn() => \expect(['a' => 1], 'MESSAGE')->a->toBe(2)))
        ->toStartWith("MESSAGE\n");
    \expect(\failureOf(fn() => \expect(fn() => null, 'MESSAGE')->toThrow(RuntimeException::class)))
        ->toStartWith("MESSAGE\n");
});
