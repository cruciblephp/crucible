<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Tests\Runner;

use LogicException;
use LucianoPereira\Crucible\Attributes\CoversClass;
use LucianoPereira\Crucible\Dialect\Pest\PestBuilder;
use LucianoPereira\Crucible\Framework\TestCase;

use function basename;
use function dirname;
use function getenv;
use function glob;
use function is_file;
use function is_string;
use function sort;
use function sprintf;
use function var_export;

/**
 * D-211: the snapshot id carries the test file's anchor, so two test files of one document may
 * declare a test of the same name without sharing a snapshot; a one-heading document keeps the id
 * it always had.
 *
 * The bridge is Spatie's package, so the proof runs it: `spatie/phpunit-snapshot-assertions` is a
 * development dependency of this repository, and each case builds a project, runs the CLI twice —
 * once to write, once to compare — and reads the files it wrote.
 */
#[CoversClass(PestBuilder::class)]
final class SnapshotAnchorTest extends TestCase
{
    use MarkdownProject;

    private ?string $oracle = null;

    protected function setUp(): void
    {
        $this->oracle = $this->oracleAutoload();

        if ($this->oracle === null) {
            $this->markTestSkipped('No spatie/phpunit-snapshot-assertions oracle — set CRUCIBLE_SNAPSHOT_ORACLE or install snapshot-oracle/.');
        }
    }

    /**
     * The oracle's autoloader: `CRUCIBLE_SNAPSHOT_ORACLE` first, then the gitignored
     * `snapshot-oracle/` beside the repository. Real PHPUnit stays out of the project's
     * vendor, where the self-hosted suite refuses it (D-202).
     */
    private function oracleAutoload(): ?string
    {
        $paths = [
            getenv('CRUCIBLE_SNAPSHOT_ORACLE'),
            dirname(__DIR__, 3) . '/snapshot-oracle/vendor/autoload.php',
        ];

        foreach ($paths as $path) {
            if (is_string($path) && $path !== '' && is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    protected function configuration(): string
    {
        if ($this->oracle === null) {
            throw new LogicException('The snapshot oracle was not resolved.');
        }

        return sprintf(<<<'PHP'
            <?php

            declare(strict_types=1);

            use LucianoPereira\Crucible\Configuration\Crucible;

            return Crucible::configure()
                ->bootstrap(%s)
                ->colors(false)
                ->testSuite('Unit', ['tests']);
            PHP, var_export($this->oracle, true));
    }

    public function testSnapshotIdsCarryTheAnchorOnlyWhenTheDocumentHasSeveralFiles(): void
    {
        $cases = [
            'tests/Snap.crucible.md' => [<<<'MD'
                # Snapshots

                ## One

                ```php
                class SnapCase extends \PHPUnit\Framework\TestCase {}

                uses(SnapCase::class);

                test('same', function () {
                    $this->assertMatchesSnapshot('one');
                });
                ```

                ## Two

                ```php
                uses(SnapCase::class);

                test('same', function () {
                    $this->assertMatchesSnapshot('two');
                });
                ```
                MD, ['Snap.one__same__1.txt', 'Snap.two__same__1.txt']],
            'tests/Single.crucible.md' => [<<<'MD'
                # Single

                ```php
                class SingleCase extends \PHPUnit\Framework\TestCase {}

                uses(SingleCase::class);

                test('same', function () {
                    $this->assertMatchesSnapshot('alpha');
                });
                ```
                MD, ['Single__same__1.txt']],
        ];

        foreach ($cases as $file => [$markdown, $expected]) {
            $this->withProject([$file => $markdown], function (string $root) use ($file, $expected): void {
                [$write] = $this->run($root);
                self::assertSame(0, $write, $file . ': the first run writes the snapshots');
                self::assertSame($expected, $this->snapshots($root), $file . ': each test file has its own id');

                [$compare] = $this->run($root);
                self::assertSame(0, $compare, $file . ': the second run compares them');
            });
        }
    }

    /** @return list<string> */
    private function snapshots(string $root): array
    {
        $files = glob($root . '/tests/__snapshots__/*');

        if ($files === false) {
            $files = [];
        }

        $names = [];

        foreach ($files as $file) {
            $names[] = basename($file);
        }

        sort($names);

        return $names;
    }
}
