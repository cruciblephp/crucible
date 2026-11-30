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
use LucianoPereira\Crucible\CLI\Commands\RunTestsCommand;
use LucianoPereira\Crucible\Extension\CheckRunner;
use LucianoPereira\Crucible\Framework\TestCase;
use LucianoPereira\Crucible\Runner\Process\Supervisor;
use LucianoPereira\Crucible\Runner\TestRunner;

use function dirname;
use function explode;
use function fclose;
use function file_get_contents;
use function file_put_contents;
use function getenv;
use function is_array;
use function is_dir;
use function is_file;
use function is_resource;
use function is_string;
use function json_decode;
use function mkdir;
use function proc_close;
use function proc_open;
use function rmdir;
use function scandir;
use function stream_get_contents;
use function sys_get_temp_dir;
use function trim;
use function uniqid;
use function unlink;
use function var_export;

use const PHP_BINARY;

/**
 * D-204: static checks run before the tests, and the stop options decide
 * whether a static failure ends the run there. The real binary on a project
 * with one passing test and a command gate, read from its event stream.
 */
#[CoversClass(RunTestsCommand::class)]
#[CoversClass(TestRunner::class)]
#[CoversClass(Supervisor::class)]
#[CoversClass(CheckRunner::class)]
final class StaticChecksFirstTest extends TestCase
{
    private string $project = '';

    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/crucible-static-first-' . uniqid();
        mkdir($this->project . '/tests', 0o777, true);

        file_put_contents($this->project . '/tests/ExampleTest.php', <<<'SOURCE'
            <?php

            declare(strict_types=1);

            final class ExampleTest extends \LucianoPereira\Crucible\Framework\TestCase
            {
                public function testItRuns(): void
                {
                    self::assertTrue(true);
                }
            }
            SOURCE);
    }

    protected function tearDown(): void
    {
        $this->remove($this->project);
    }

    public function testAStaticCheckRunsBeforeTheFirstTest(): void
    {
        $this->configure(exit: 1, stop: '');

        [$exit, $stdout, $events] = $this->crucible([]);

        self::assertSame(['run:start', 'check:finish', 'test:start', 'test:finish', 'run:finish'], $events, $stdout);
        self::assertSame(1, $exit, $stdout);
        self::assertStringContainsString('Checks: 1 run, 1 failed.', $stdout);
        self::assertStringNotContainsString('Tests not run', $stdout);
    }

    public function testUnderAStopOptionAStaticFailureEndsTheRunBeforeTheTests(): void
    {
        $this->configure(exit: 1, stop: '->stopOnFailure()');

        [$exit, $stdout, $events] = $this->crucible([]);

        self::assertSame(['run:start', 'check:finish', 'run:finish'], $events, $stdout);
        self::assertSame(1, $exit, $stdout);
        self::assertStringContainsString('Tests not run: 1. A check failed before them, and the stop options end the run there.', $stdout);
    }

    public function testTheWorkersStopTheSameWay(): void
    {
        $this->configure(exit: 1, stop: '->stopOnDefect()');

        [$exit, $stdout, $events] = $this->crucible(['--parallel', '2']);

        self::assertSame(['run:start', 'check:finish', 'run:finish'], $events, $stdout);
        self::assertSame(1, $exit, $stdout);
        self::assertStringContainsString('Tests not run: 1.', $stdout);
    }

    public function testAPassingStaticCheckLetsTheTestsRun(): void
    {
        $this->configure(exit: 0, stop: '->stopOnFailure()');

        [$exit, $stdout, $events] = $this->crucible([]);

        self::assertSame(['run:start', 'check:finish', 'test:start', 'test:finish', 'run:finish'], $events, $stdout);
        self::assertSame(0, $exit, $stdout);
    }

    private function configure(int $exit, string $stop): void
    {
        $command = var_export([PHP_BINARY, '-r', 'exit(' . $exit . ');'], true);

        file_put_contents($this->project . '/crucible.php', <<<PHP
            <?php

            declare(strict_types=1);

            use LucianoPereira\\Crucible\\Configuration\\Crucible;

            return Crucible::configure()
                ->testSuite('unit', 'tests')
                ->command('static', {$command})
                {$stop};
            PHP);
    }

    /**
     * @param list<string> $arguments
     *
     * @return array{int, string, list<string>} the exit code, stdout, and the stream's event names
     */
    private function crucible(array $arguments): array
    {
        $log     = $this->project . '/events.ndjson';
        $process = proc_open(
            [PHP_BINARY, dirname(__DIR__, 3) . '/crucible', ...$arguments, '--log-events-json', $log],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $this->project,
            ['NO_COLOR' => '1', 'TERM' => 'dumb', 'PATH' => (string) getenv('PATH')],
        );

        if (!is_resource($process)) {
            self::fail('crucible could not be started.');
        }

        $stdout = (string) stream_get_contents($pipes[1]);
        $stdout .= (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);

        $events = [];

        foreach (explode("\n", trim((string) @file_get_contents($log))) as $line) {
            $decoded = json_decode($line, true);

            if (is_array($decoded) && is_string($decoded['event'] ?? null)) {
                $events[] = $decoded['event'];
            }
        }

        return [$exit, $stdout, $events];
    }

    private function remove(string $path): void
    {
        if (!is_dir($path)) {
            if (is_file($path)) {
                unlink($path);
            }

            return;
        }

        foreach ((array) scandir($path) as $entry) {
            if ($entry !== '.' && $entry !== '..' && is_string($entry)) {
                $this->remove($path . '/' . $entry);
            }
        }

        rmdir($path);
    }
}
