<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Runner;

use LucianoPereira\Crucible\Event\Emitter;
use LucianoPereira\Crucible\Event\RunFinished;
use LucianoPereira\Crucible\Event\RunStarted;
use LucianoPereira\Crucible\Event\RunSummary;
use LucianoPereira\Crucible\Test\TestGroup;

use function count;
use function hrtime;

/**
 * How every runner opens a run, sequential or parallel: run:start
 * announces the planned test count, so a reader showing progress
 * against a total keeps it whichever runner ran; then the static
 * checks run (D-204), and when they stop the run it finishes there,
 * empty, with neither the tests nor the after-tests work run.
 */
final class RunOpening
{
    /**
     * @param list<TestGroup>   $groups      already scheduled
     * @param ?callable(): bool $beforeTests the static checks; true stops the run
     * @param int|float         $started     hrtime(true) when the run began
     *
     * @return ?int the planned test count, or null when the checks stopped the run
     */
    public static function open(Emitter $emitter, array $groups, ?callable $beforeTests, int|float $started): ?int
    {
        $planned = 0;

        foreach ($groups as $group) {
            $planned += count($group->tests);
        }

        $emitter->emit(new RunStarted(tests: $planned));

        if ($beforeTests !== null && $beforeTests()) {
            $emitter->emit(new RunFinished(new RunSummary(), (hrtime(true) - $started) / 1e9, false));

            return null;
        }

        return $planned;
    }
}
