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

use function is_string;
use function sprintf;

/**
 * A filesystem test on a path: a value that is not a string never holds,
 * and the failure names the path, after the kind of entry when the
 * assertion names one ("file", "directory").
 */
abstract class PathConstraint extends Constraint
{
    #[Override]
    public function matches(mixed $other): bool
    {
        return is_string($other) && $this->holds($other);
    }

    abstract protected function holds(string $path): bool;

    /** The kind of entry the failure names before the path, or none. */
    protected function noun(): string
    {
        return '';
    }

    #[Override]
    protected function failureDescription(mixed $other): string
    {
        $noun = $this->noun();

        return sprintf('Failed asserting that %s"%s" %s.', $noun === '' ? '' : $noun . ' ', is_string($other) ? $other : '', $this->toString());
    }
}
