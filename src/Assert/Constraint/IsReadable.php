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

use function is_readable;

final class IsReadable extends PathConstraint
{
    public function toString(): string
    {
        return 'is readable';
    }

    #[Override]
    protected function holds(string $path): bool
    {
        return is_readable($path);
    }
}
