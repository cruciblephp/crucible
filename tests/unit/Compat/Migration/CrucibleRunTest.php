<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Tests\Compat\Migration;

use LucianoPereira\Crucible\Attributes\CoversClass;
use LucianoPereira\Crucible\Compat\Migration\CrucibleRun;
use LucianoPereira\Crucible\Framework\TestCase;

use function file_put_contents;
use function implode;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;

use const PHP_BINARY;

#[CoversClass(CrucibleRun::class)]
final class CrucibleRunTest extends TestCase
{
    /** @var non-empty-string */
    private string $file;

    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir() . '/crucible-crucible-run-test-' . uniqid() . '.ndjson';
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
    }

    public function testTheChildIsTheBinaryAloneWithItsArguments(): void
    {
        // compat-check needs both engines live on a pest project. The
        // crucible script holds Pest's family back before the autoloader
        // (D-203), so the child carries no prelude of its own any more.
        $command = CrucibleRun::command('/bin/crucible', ['--filter', 'x'], '/tmp/events.ndjson');

        self::assertSame(
            [PHP_BINARY, '/bin/crucible', '--filter', 'x', '--log-events-json', '/tmp/events.ndjson'],
            $command,
        );
    }

    public function testKeepsOnlyTestFinishEventsKeyedById(): void
    {
        $this->write([
            '{"event":"run:start"}',
            '{"event":"test:finish","id":"App\\\\FormatterTest::testConstruct","outcome":"pass"}',
            '{"event":"test:finish","id":"App\\\\HandlerTest::testConstruct","outcome":"fail"}',
            '{"event":"run:finish"}',
        ]);

        $outcomes = CrucibleRun::parseEvents($this->file);

        $this->assertSame([
            'App\FormatterTest::testConstruct' => 'pass',
            'App\HandlerTest::testConstruct'   => 'fail',
        ], $outcomes);
    }

    public function testMalformedLinesAreIgnored(): void
    {
        $this->write([
            'not json at all',
            '{"event":"test:finish","id":"App\\\\T::testIt","outcome":"pass"}',
            '{"event":"test:finish","id":"App\\\\T::missingOutcome"}',
            '{"event":"test:finish","outcome":"pass"}',
        ]);

        $outcomes = CrucibleRun::parseEvents($this->file);

        $this->assertSame(['App\T::testIt' => 'pass'], $outcomes);
    }

    public function testAFailingTestKeepsItsMessageForTheDriftReport(): void
    {
        $this->write([
            '{"event":"test:finish","id":"tests/A.pest.php::throws","outcome":"fail","error":{"message":"Expected no Throwable to be thrown"}}',
            '{"event":"test:finish","id":"tests/A.pest.php::passes","outcome":"pass"}',
        ]);

        $this->assertSame(
            ['tests/A.pest.php::throws' => 'Expected no Throwable to be thrown'],
            CrucibleRun::parseMessages($this->file),
        );
    }

    public function testNoEventsFileYieldsNoOutcomes(): void
    {
        $this->assertSame([], CrucibleRun::parseEvents($this->file));
    }

    /**
     * @param list<non-empty-string> $lines
     */
    private function write(array $lines): void
    {
        file_put_contents($this->file, implode("\n", $lines) . "\n");
    }
}
