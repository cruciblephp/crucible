<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Reporting\Subscriber\Subscribers;

use LucianoPereira\Crucible\Event\Envelope;
use LucianoPereira\Crucible\Event\RunFinished;
use LucianoPereira\Crucible\Event\TestFinished;
use LucianoPereira\Crucible\Reporting\Subscriber\FileBackedSubscriber;
use LucianoPereira\Crucible\Reporting\TestDoxDocument;
use Override;

use function fwrite;

/**
 * A spec --testdox-* target, on the subscriber path every other
 * file-backed writer takes. The listing itself is
 * {@see TestDoxDocument}'s, shared by every spelling so no file target
 * can disagree with another about what ran; a spelling only chooses
 * how the finished listing is written.
 */
abstract class TestDoxSubscriber extends FileBackedSubscriber
{
    private readonly TestDoxDocument $document;

    /** @param string $spelling text, html or summary, as the subscriber's label names it */
    public function __construct(string $output, string $spelling)
    {
        parent::__construct($output, "the testdox {$spelling} subscriber");

        $this->document = new TestDoxDocument();
    }

    #[Override]
    protected function write(Envelope $envelope): void
    {
        $event = $envelope->event;

        if ($event instanceof TestFinished) {
            $this->document->record($event);

            return;
        }

        if ($event instanceof RunFinished) {
            fwrite($this->stream, $this->rendered($this->document, $event));
        }
    }

    /** The finished listing in this spelling. */
    abstract protected function rendered(TestDoxDocument $document, RunFinished $run): string;
}
