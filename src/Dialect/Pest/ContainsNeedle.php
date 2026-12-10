<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Dialect\Pest;

use LucianoPereira\Crucible\Assert\Constraint\Constraint;
use LucianoPereira\Crucible\Assert\Constraint\StringContains;
use LucianoPereira\Crucible\Assert\Constraint\TraversableContains;
use LucianoPereira\Crucible\Assert\PhpUnitExporter;
use Override;

use function is_string;

/**
 * toContain()'s two readings, chosen by each subject rather than once
 * per call.
 *
 * A string subject is searched for the needle as a substring, the needle
 * read through the same cast the cast family reads a subject with;
 * anything else is searched for the needle itself, by identity. Measured
 * against Pest 5.1.1: `expect('a1')->toContain(1)` passes, and
 * `expect(['abc'])->each->toContain('b')` passes because each item is the
 * subject. Choosing once from the container's type failed both, and
 * under `->not` passed what the incumbent fails.
 *
 * evaluate() is replaced wholesale, the documented extension point, so
 * each reading fails in its own words.
 */
final class ContainsNeedle extends Constraint
{
    /**
     * @param ?string $needleAsString the needle as a string subject reads it; null when PHP cannot render it
     */
    public function __construct(
        private readonly mixed $needle,
        private readonly ?string $needleAsString,
    ) {}

    #[Override]
    public function evaluate(mixed $other, string $description = '', bool $returnResult = false): ?bool
    {
        return $this->reading($other)->evaluate($other, $description, $returnResult);
    }

    public function toString(): string
    {
        return 'contains ' . PhpUnitExporter::export($this->needle);
    }

    /**
     * An object with no __toString cannot be looked for in a string.
     * Measured, the incumbent dies there with PHP's own Error, in both
     * forms; declining gives the same answer, which is none, so `->not`
     * cannot turn it into a pass (D-105).
     */
    private function reading(mixed $other): Constraint
    {
        if (!is_string($other)) {
            return new TraversableContains($this->needle, strict: true);
        }

        if ($this->needleAsString === null) {
            throw new InvalidExpectationValue('This expectation may only look in a string for a needle that can be read as a string.');
        }

        return new StringContains($this->needleAsString);
    }
}
