<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Coverage;

use function rtrim;
use function sprintf;

/**
 * A CRAP index or a coverage percentage as the incumbent's Clover,
 * OpenClover, Crap4J and method rows print it: at most two decimals,
 * with no trailing zero and no bare point, so 1, 50, 37.5 and 4.12.
 *
 * Rounded as sprintf rounds the binary value, never through round()
 * first: an exact half goes to the even digit, so a CRAP of 4.125
 * prints 4.12 where round() makes it 4.13.
 */
final class ReportNumber
{
    public static function format(float $value): string
    {
        return rtrim(rtrim(sprintf('%.2F', $value), '0'), '.');
    }
}
