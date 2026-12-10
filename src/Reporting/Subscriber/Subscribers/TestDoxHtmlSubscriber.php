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

/** The spec's --testdox-html target. */
// @phpcpd-ignore-clone a subscriber is declared as a third party's would be: its attribute, its spelling, its rendering
#[Subscriber(
    key: 'testdox-html',
    description: 'Write the documentation view as a standalone HTML page.',
    comment: 'Self-contained: inline styles, no scripts, no requests — openable straight from a CI artifact.',
    params: [
        ['name' => 'output', 'type' => 'string', 'required' => true, 'description' => 'Output file path'],
    ],
)]
final class TestDoxHtmlSubscriber extends TestDoxSubscriber
{
    public function __construct(string $output)
    {
        parent::__construct($output, 'html');
    }

    #[Override]
    protected function rendered(TestDoxDocument $document, RunFinished $run): string
    {
        return $document->html($run);
    }
}
