<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Console\Runtime;

use LucianoPereira\Crucible\Console\Screen\Buffer;
use LucianoPereira\Crucible\Console\Terminal\Terminal;

use function max;

/**
 * Presents a component on the whole alternate screen.
 *
 * The alternate screen is the one thing that makes a full-screen view safe
 * to put in front of a build — nothing it draws is kept, so a run watched
 * this way still leaves the terminal holding whatever was there before.
 */
final class FullscreenPresenter extends AlternateScreenPresenter
{
    public function viewportWidth(Terminal $terminal): int
    {
        return max(1, $terminal->columns());
    }

    /** The rows available to a component here: the whole screen. */
    public function viewportHeight(Terminal $terminal): int
    {
        return max(1, $terminal->lines());
    }

    public function present(Terminal $terminal, Buffer $buffer): void
    {
        $this->draw($terminal, $buffer);
    }
}
