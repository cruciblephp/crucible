<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Extension;

/**
 * What a run's tests produce that a check may read (D-204). A check that
 * reads one runs after the tests in a run that produces it, and before them,
 * on the last run's, otherwise.
 */
enum TestOutput: string
{
    /** The per-test line coverage, written by a `--coverage` run. */
    case Coverage = 'coverage';

    /** What each function received and returned, written by `--observe-types`. */
    case ObservedTypes = 'observed-types';
}
