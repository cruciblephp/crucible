<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Tests\Runner;

use LucianoPereira\Crucible\Attributes\CoversClass;
use LucianoPereira\Crucible\Dialect\Pest\PestBuilder;
use LucianoPereira\Crucible\Framework\TestCase;
use LucianoPereira\Crucible\Test\TestDefinition;
use LucianoPereira\Crucible\Test\TestGroup;
use LucianoPereira\Crucible\Tests\Support\TemporaryTree;

use function array_map;

/**
 * D-211: one test file of a document that cannot compile is one errored test, not a lost
 * document; and a test file's top-level variables belong to it, not to the next.
 */
#[CoversClass(PestBuilder::class)]
final class MarkdownCellFailureTest extends TestCase
{
    use MarkdownProject;

    public function testACellThatDoesNotCompileBecomesAnErroredTestAndTheNextStillRuns(): void
    {
        $group = $this->build(<<<'MD'
            # Doc

            ## Broken

            ```php
            this is not php;
            ```

            ## Good

            ```php
            test('good', function (): void {
                expect(true)->toBeTrue();
            });
            ```
            MD);

        self::assertCount(2, $group->tests);
        self::assertSame('compile error', $group->tests[0]->id->name);
        self::assertSame('good', $group->tests[1]->id->name);
    }

    public function testOneCellsTopLevelVariablesDoNotLeakIntoTheNext(): void
    {
        $group = $this->build(<<<'MD'
            # Doc

            ## One

            ```php
            $shared = 'one';
            test('one', function (): void {
                expect(true)->toBeTrue();
            });
            ```

            ## Two

            ```php
            if (isset($shared)) {
                throw new RuntimeException('leaked');
            }

            test('two', function (): void {
                expect(true)->toBeTrue();
            });
            ```
            MD);

        self::assertSame(
            ['one', 'two'],
            array_map(static fn(TestDefinition $test): string => $test->id->name, $group->tests),
            'the second test file did not see the first one\'s variable',
        );
    }

    private function build(string $markdown): TestGroup
    {
        $root = $this->project(['tests/Doc.crucible.md' => $markdown]);

        try {
            return (new PestBuilder())->build($root . '/tests/Doc.crucible.md', 'tests/Doc.crucible.md');
        } finally {
            TemporaryTree::remove($root);
        }
    }
}
