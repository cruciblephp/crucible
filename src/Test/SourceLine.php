<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Test;

/**
 * A declaration's line as a test carries it (D-201): reflection answers
 * `false` for code it has no source for, and a test then has no line.
 */
final class SourceLine
{
    public static function of(int|false $line): ?int
    {
        return $line === false ? null : $line;
    }
}
