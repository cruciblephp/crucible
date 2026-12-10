<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Assert\Constraint;

use LucianoPereira\Crucible\Assert\ComparisonFailure;
use LucianoPereira\Crucible\Assert\Differ;
use LucianoPereira\Crucible\Assert\Exporter;
use Override;

use function is_string;

/**
 * String equality after both sides pass through the subclass's
 * normalize(); the description and the diff show the normalized forms,
 * so a failure shows what was compared.
 */
abstract class NormalizedStringEquality extends Constraint
{
    public function __construct(
        private readonly string $expected,
    ) {}

    #[Override]
    public function matches(mixed $other): bool
    {
        return is_string($other) && static::normalize($other) === static::normalize($this->expected);
    }

    public function toString(): string
    {
        return 'is equal to "' . static::normalize($this->expected) . '" ignoring ' . $this->ignoring();
    }

    #[Override]
    protected function comparison(mixed $other): ?ComparisonFailure
    {
        if (!is_string($other)) {
            return null;
        }

        $expected = Exporter::export(static::normalize($this->expected));
        $actual   = Exporter::export(static::normalize($other));

        return new ComparisonFailure($expected, $actual, Differ::diff($expected, $actual));
    }

    abstract public static function normalize(string $string): string;

    /** What the comparison ignores, as the description names it. */
    abstract protected function ignoring(): string;
}
