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
use LucianoPereira\Crucible\Compat\DeclaredNamesFile;
use LucianoPereira\Crucible\Coverage\CacheManifest;
use LucianoPereira\Crucible\Framework\TestCase;
use LucianoPereira\Crucible\Version;

use function array_keys;
use function dirname;
use function fclose;
use function file_get_contents;
use function file_put_contents;
use function getenv;
use function is_dir;
use function is_file;
use function is_resource;
use function is_string;
use function json_decode;
use function json_encode;
use function mkdir;
use function proc_close;
use function proc_open;
use function rmdir;
use function scandir;
use function stream_get_contents;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;

use const PHP_BINARY;

/**
 * D-205: before its checks, a run flushes a cache another Crucible wrote and
 * writes the declared names as data. The real binary on a temporary project.
 */
#[CoversClass(RunTestsCommand::class)]
#[CoversClass(DeclaredNamesFile::class)]
#[CoversClass(CacheManifest::class)]
final class CachePrepareTest extends TestCase
{
    private string $project = '';

    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/crucible-cache-prepare-' . uniqid();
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

        file_put_contents($this->project . '/crucible.php', <<<'PHP'
            <?php

            declare(strict_types=1);

            use LucianoPereira\Crucible\Configuration\Crucible;

            return Crucible::configure()
                ->testSuite('unit', 'tests')
                ->phpunitCompatibility();
            PHP);
    }

    protected function tearDown(): void
    {
        $this->remove($this->project);
    }

    public function testARunWritesTheDeclarationsAsData(): void
    {
        [$exit, $stdout] = $this->crucible([]);

        self::assertSame(0, $exit, $stdout);

        $file = json_decode((string) file_get_contents($this->project . '/.crucible.cache/declared-names.json'), true);

        self::assertIsArray($file);
        self::assertSame(1, $file['version'] ?? null);
        self::assertSame(['phpunit'], $file['declared'] ?? null);

        $names = $file['names'] ?? null;
        self::assertIsArray($names);
        self::assertSame(['mockery', 'phpunit'], array_keys($names));

        $mockery = $names['mockery'];
        self::assertIsArray($mockery);
        self::assertSame('->mockeryCompatibility()', $mockery['declaration'] ?? null);

        $phpunit = $names['phpunit'];
        self::assertIsArray($phpunit);
        $aliases = $phpunit['aliases'] ?? null;
        self::assertIsArray($aliases);
        self::assertSame(\LucianoPereira\Crucible\Framework\TestCase::class, $aliases[\PHPUnit\Framework\TestCase::class] ?? null);
        self::assertArrayHasKey('declared-names.json', CacheManifest::artifacts($this->project . '/.crucible.cache'));
    }

    public function testACacheAnotherCrucibleWroteIsFlushedAndWhatItDoesNotListIsKept(): void
    {
        $cache = $this->project . '/.crucible.cache';
        mkdir($cache);
        file_put_contents($cache . '/coverage-lines.json', '{"version":2}');
        file_put_contents($cache . '/unlisted.json', '{}');
        file_put_contents($cache . '/manifest.json', (string) json_encode([
            'version'   => 1,
            'crucible'  => '0.0.1',
            'artifacts' => ['coverage-lines.json' => ['version' => 2, 'sha256' => 'x']],
        ]));

        [$exit, $stdout] = $this->crucible([]);

        self::assertSame(0, $exit, $stdout);
        self::assertStringContainsString('Cache written by Crucible 0.0.1, flushed for ' . Version::NUMBER . '.', $stdout);
        self::assertFileDoesNotExist($cache . '/coverage-lines.json');
        self::assertFileExists($cache . '/unlisted.json');
        $manifest = json_decode((string) file_get_contents($cache . '/manifest.json'), true);

        self::assertIsArray($manifest);
        self::assertSame(Version::NUMBER, $manifest['crucible'] ?? null);
    }

    public function testAListingWritesNothing(): void
    {
        [$exit, $stdout] = $this->crucible(['--list-tests']);

        self::assertSame(0, $exit, $stdout);
        self::assertFileDoesNotExist($this->project . '/.crucible.cache/declared-names.json');
    }

    /**
     * @param list<string> $arguments
     *
     * @return array{int, string}
     */
    private function crucible(array $arguments): array
    {
        $process = proc_open(
            [PHP_BINARY, dirname(__DIR__, 3) . '/crucible', ...$arguments],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $this->project,
            ['NO_COLOR' => '1', 'TERM' => 'dumb', 'PATH' => (string) getenv('PATH')],
        );

        if (!is_resource($process)) {
            self::fail('crucible could not be started.');
        }

        $stdout = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $stdout];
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
