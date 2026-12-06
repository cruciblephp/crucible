<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Tests\Runner;

use LucianoPereira\Crucible\Framework\TestCase;

/**
 * D-211: two test files of a document may declare the same test name; `--process-isolation`
 * must still give each its own process. The probe sets a global in the first and checks it is
 * absent in the second — one process shares it, two do not.
 */
final class MarkdownIsolationTest extends TestCase
{
    use MarkdownProject;

    public function testTwoTestFilesWithTheSameNameAreIsolatedFromEachOther(): void
    {
        $markdown = <<<'MD'
            # Same names

            ## One

            ```php
            test('same', function (): void {
                $GLOBALS['crucible_isolation_probe'] = true;
                expect(true)->toBeTrue();
            });
            ```

            ## Two

            ```php
            test('same', function (): void {
                expect(isset($GLOBALS['crucible_isolation_probe']))->toBeFalse();
            });
            ```
            MD;

        $this->withProject(['tests/Doc.crucible.md' => $markdown], function (string $root): void {
            [$exit] = $this->run($root, ['--process-isolation']);

            self::assertSame(0, $exit, 'each test file has its own process');
        });
    }
}
