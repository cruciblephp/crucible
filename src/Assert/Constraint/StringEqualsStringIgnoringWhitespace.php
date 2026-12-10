<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Assert\Constraint;

use Override;

use function preg_replace;
use function trim;

/**
 * Whitespace-insensitive string equality: every run of whitespace
 * collapses to one space and the ends are trimmed.
 *
 * Collapsed, not removed — observed, because the two readings disagree
 * on the case that matters: "a b" and "ab" are NOT equal here, so the
 * assertion still distinguishes two words from one. Tabs, newlines and
 * CRLF all reduce to the same single space.
 */
final class StringEqualsStringIgnoringWhitespace extends NormalizedStringEquality
{
    #[Override]
    public static function normalize(string $string): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $string));
    }

    #[Override]
    protected function ignoring(): string
    {
        return 'whitespace';
    }
}
