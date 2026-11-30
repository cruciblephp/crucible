<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Tests\CLI;

use LucianoPereira\Crucible\Attributes\CoversClass;
use LucianoPereira\Crucible\CLI\CliOptions;
use LucianoPereira\Crucible\CLI\Commands\RunTestsCommand;
use LucianoPereira\Crucible\Configuration\Crucible;
use LucianoPereira\Crucible\Console\Runtime\Runtime;
use LucianoPereira\Crucible\Console\Terminal\Capabilities;
use LucianoPereira\Crucible\Console\Terminal\FakeTerminal;
use LucianoPereira\Crucible\Framework\TestCase;
use LucianoPereira\Crucible\Reporting\MapView;
use ReflectionMethod;
use ReflectionProperty;

use function function_exists;
use function pcntl_alarm;
use function pcntl_signal;

use const SIG_DFL;
use const SIGALRM;

/**
 * The map a default run opens before discovery gets what the run computed.
 *
 * ⚠ The map is opened before the view is selected, from a list of the
 * params it takes; a param missing there reaches every other view and
 * silently not the default one. This is the only test that opens the map
 * the way a run does: the map's own tests construct it by hand.
 */
#[CoversClass(RunTestsCommand::class)]
final class OpenedMapTest extends TestCase
{
    protected function setUp(): void
    {
        Capabilities::forceAnimation(true);
        Runtime::setTerminal(new FakeTerminal());
    }

    protected function tearDown(): void
    {
        // The opened frame arms the view's one-second alarm; see MapViewTest.
        if (function_exists('pcntl_alarm')) {
            pcntl_alarm(0);
            pcntl_signal(SIGALRM, SIG_DFL);
        }

        Capabilities::reset();
        Runtime::reset();
    }

    public function testTheOpenedMapGetsTheConfigurationAndTheDeclaredNames(): void
    {
        $options = CliOptions::fromArgv(['crucible']);

        self::assertInstanceOf(CliOptions::class, $options);

        $configuration = Crucible::configure()->phpunitCompatibility()->build();
        $open          = new ReflectionMethod(RunTestsCommand::class, 'openGrid');
        $map           = $open->invoke(new RunTestsCommand(), $options, $configuration, 'crucible.php');

        self::assertInstanceOf(MapView::class, $map, 'a redrawable terminal opens the map');

        try {
            self::assertSame('crucible.php', (new ReflectionProperty(MapView::class, 'configuration'))->getValue($map));
            self::assertSame(
                'Aliased: PHPUnit names, answered by Crucible (->phpunitCompatibility())',
                (new ReflectionProperty(MapView::class, 'aliased'))->getValue($map),
                'the declared names reach the default view too',
            );
        } finally {
            (new ReflectionMethod(MapView::class, 'close'))->invoke($map);
        }
    }
}
