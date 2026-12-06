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
 * D-211/D-213: two test files of a document may declare the same name. A dependency in the
 * later file must still wait for its prerequisite in that same file; keying the repair pass by
 * the bare name merged the two `same` tests into one block and ran the dependent early.
 */
final class MarkdownDependencyOrderTest extends TestCase
{
    use MarkdownProject;

    public function testADependencyInALaterTestFileWaitsForItsPrerequisite(): void
    {
        $markdown = <<<'MD'
            # Doc

            ## One

            ```php
            test('same', function (): void {
                expect(true)->toBeTrue();
            });
            ```

            ## Two

            ```php
            test('helper', function (): int {
                expect(true)->toBeTrue();

                return 7;
            });

            test('same', function (int $value): void {
                expect($value)->toBe(7);
            })->depends('helper');
            ```
            MD;

        $this->withProject(['tests/Doc.crucible.md' => $markdown], function (string $root): void {
            [$exit, $outcomes] = $this->run($root);

            self::assertSame(0, $exit, 'the run passes');
            self::assertSame(
                'pass',
                $outcomes['tests/Doc.crucible.md#two::same'] ?? null,
                'the dependent test ran after its prerequisite, not skipped',
            );
        });
    }
}
