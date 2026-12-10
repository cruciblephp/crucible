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

use function str_replace;

final class StringEqualsStringIgnoringLineEndings extends NormalizedStringEquality
{
    #[Override]
    public static function normalize(string $string): string
    {
        return str_replace(["\r\n", "\r"], "\n", $string);
    }

    #[Override]
    protected function ignoring(): string
    {
        return 'line endings';
    }
}
