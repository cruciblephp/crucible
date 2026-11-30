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
 * A check that reads what the tests produce (D-204). Checks run before the
 * tests, since a static failure makes the tests' verdict worth little; a check
 * that reads this run's output cannot, so it says which output it reads, and
 * the run orders it after the tests whenever the run produces that output.
 */
interface ReadsTestOutput extends Check
{
    /**
     * @return list<TestOutput>
     */
    public function reads(): array;
}
