<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Tests\PHPStan;

use LucianoPereira\Crucible\Attributes\Group;
use LucianoPereira\Crucible\Framework\TestCase;

use function file_put_contents;
use function is_dir;
use function is_file;
use function is_string;
use function json_encode;
use function mkdir;
use function rmdir;
use function scandir;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;

/**
 * D-206: the analysis-time aliases follow what crucible.php declares, read
 * from the `declared-names.json` a run writes (D-205). A project that declares
 * nothing fails analysis on a PHPUnit-shaped class, as its run would; declared,
 * it analyses clean; with no file, the loadability rule of D-049 stands.
 *
 * PHPStan runs in a project of its own here, so the aliases this test process
 * may already hold do not reach it: each analysis is a fresh PHPStan process.
 */
#[Group('phpstan-blackbox')]
final class DeclaredAnalysisTest extends TestCase
{
    private string $project = '';

    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/crucible-declared-analysis-' . uniqid();
        mkdir($this->project . '/src', 0o777, true);

        file_put_contents($this->project . '/src/ProbeCase.php', <<<'PHP_WRAP'
        <?php
        
        declare(strict_types=1);
        
        namespace Probe;
        
        abstract class ProbeCase extends \PHPUnit\Framework\TestCase
        {
        }
        PHP_WRAP);
    }

    protected function tearDown(): void
    {
        $this->remove($this->project);
    }

    public function testUndeclaredThePhpUnitParentIsNotFound(): void
    {
        $this->declare([]);

        self::assertContains(
            'class.notFound: Class Probe\ProbeCase extends unknown class PHPUnit\Framework\TestCase.',
            $this->analyse(),
        );
    }

    public function testDeclaredItAnalysesClean(): void
    {
        $this->declare(['phpunit']);

        self::assertSame([], $this->analyse());
    }

    public function testWithNoFileTheLoadabilityRuleStands(): void
    {
        self::assertSame([], $this->analyse());
    }

    /**
     * @param list<string> $declared
     */
    private function declare(array $declared): void
    {
        mkdir($this->project . '/.crucible.cache');
        file_put_contents($this->project . '/.crucible.cache/declared-names.json', (string) json_encode(['version' => 1, 'declared' => $declared]));
    }

    /**
     * @return list<string>
     */
    private function analyse(): array
    {
        return Analysis::rendered(Analysis::run(
            [$this->project . '/src'],
            [Analysis::root() . '/phpstan/extension.neon'],
            directory: $this->project . '/phpstan',
            project: $this->project,
        ));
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
