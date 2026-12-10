<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Reporting\Subscriber\Subscribers;

use LucianoPereira\Crucible\Event\RunFinished;
use LucianoPereira\Crucible\Reporting\Subscriber\Subscriber;
use LucianoPereira\Crucible\Reporting\TestDoxDocument;
use Override;

/** The spec's --testdox-summary target. */
#[Subscriber(
    key: 'testdox-summary',
    description: 'Write only the run tally, without the per-test listing.',
    comment: 'For a consumer that wants the verdict and none of the listing.',
    params: [
        ['name' => 'output', 'type' => 'string', 'required' => true, 'description' => 'Output file path'],
    ],
)]
final class TestDoxSummarySubscriber extends TestDoxSubscriber
{
    public function __construct(string $output)
    {
        parent::__construct($output, 'summary');
    }

    #[Override]
    protected function rendered(TestDoxDocument $document, RunFinished $run): string
    {
        return $document->summary($run);
    }
}
