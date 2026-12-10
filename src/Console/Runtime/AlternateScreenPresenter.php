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
use LucianoPereira\Crucible\Console\Screen\Reconciler;
use LucianoPereira\Crucible\Console\Support\Sequence;
use LucianoPereira\Crucible\Console\Terminal\Terminal;

/**
 * A presenter that draws on the alternate screen: it owns every row while
 * it runs, and leaving it puts the terminal back byte for byte, whatever
 * was there before. A subclass decides only what a frame looks like.
 *
 * ⚠ Every frame is drawn from the home position. {@see Reconciler} works
 * in offsets from wherever the cursor sits, so without the explicit home
 * a frame that redrew fewer rows than the last would leave the anchor
 * adrift and the next diff would land in the wrong place.
 */
abstract class AlternateScreenPresenter implements Presenter
{
    private readonly Reconciler $reconciler;

    private bool $entered = false;

    public function __construct(bool $decorated = true)
    {
        $this->reconciler = new Reconciler($decorated);
    }

    public function begin(Terminal $terminal): void
    {
        if ($this->entered) {
            return;
        }

        $this->entered = true;

        $terminal->write(
            Sequence::AltScreenOn->render()
            . Sequence::HideCursor->render()
            . Sequence::EraseScreen->render()
            . Sequence::CursorHome->render(),
        );
    }

    public function finish(Terminal $terminal): void
    {
        if (!$this->entered) {
            return;
        }

        $this->entered = false;

        $terminal->write(Sequence::ShowCursor->render() . Sequence::AltScreenOff->render());
    }

    /**
     * Nothing scrolls away from a screen the presenter owns entirely.
     *
     * A line that would have scrolled past belongs in the frame, so this
     * only forces the next present to redraw from scratch rather than
     * diff against a frame the caller has invalidated, or smuggle text
     * into rows that are about to be overwritten.
     */
    public function interrupt(Terminal $terminal, string $text): void
    {
        $this->reconciler->reset();
    }

    public function wrapsContent(): bool
    {
        return true;
    }

    /** Writes a frame from the home position. */
    protected function draw(Terminal $terminal, Buffer $frame): void
    {
        $terminal->write(Sequence::CursorHome->render() . $this->reconciler->reconcile($frame));
    }
}
