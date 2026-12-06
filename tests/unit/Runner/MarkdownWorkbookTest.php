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

use function bin2hex;
use function file_get_contents;
use function random_bytes;

/**
 * D-211: a document is a workbook. A definition in one test file is visible to the next, the
 * beforeAll/afterAll hooks span the document in order, a filtered run still builds the whole
 * document, and one document runs in one worker.
 */
final class MarkdownWorkbookTest extends TestCase
{
    use MarkdownProject;

    public function testADefinitionInOneTestFileIsVisibleToTheNext(): void
    {
        $function = 'workbook_shared_' . bin2hex(random_bytes(4));

        $markdown = <<<MD
            # Workbook

            ## One

            ```php
            function {$function}(): int
            {
                return 7;
            }

            test('one', function (): void {
                expect({$function}())->toBe(7);
            });
            ```

            ## Two

            ```php
            test('two', function (): void {
                expect({$function}())->toBe(7);
            });
            ```
            MD;

        $this->withProject(['tests/Doc.crucible.md' => $markdown], function (string $root): void {
            [, $outcomes] = $this->run($root);

            self::assertSame('pass', $outcomes['tests/Doc.crucible.md#one::one'] ?? null);
            self::assertSame('pass', $outcomes['tests/Doc.crucible.md#two::two'] ?? null);
        });
    }

    public function testTheDocumentsHooksRunOnceAndInDocumentOrder(): void
    {
        $markdown = <<<'MD'
            # Workbook

            ## One

            ```php
            beforeAll(function (): void {
                file_put_contents(__DIR__ . '/hooks.log', 'before-one;', FILE_APPEND);
            });

            afterAll(function (): void {
                file_put_contents(__DIR__ . '/hooks.log', 'after-one;', FILE_APPEND);
            });

            test('one', function (): void {
                expect(true)->toBeTrue();
            });
            ```

            ## Two

            ```php
            beforeAll(function (): void {
                file_put_contents(__DIR__ . '/hooks.log', 'before-two;', FILE_APPEND);
            });

            afterAll(function (): void {
                file_put_contents(__DIR__ . '/hooks.log', 'after-two;', FILE_APPEND);
            });

            test('two', function (): void {
                expect(true)->toBeTrue();
            });
            ```
            MD;

        $this->withProject(['tests/Doc.crucible.md' => $markdown], function (string $root): void {
            $this->run($root);

            self::assertSame(
                'before-one;before-two;after-one;after-two;',
                (string) @file_get_contents($root . '/tests/hooks.log'),
                'the document has one group: beforeAll in order, then afterAll in order',
            );
        });
    }

    public function testAFilteredRunStillBuildsTheEarlierTestFiles(): void
    {
        $function = 'workbook_filter_' . bin2hex(random_bytes(4));

        $markdown = <<<MD
            # Workbook

            ## One

            ```php
            function {$function}(): int
            {
                return 7;
            }

            test('one', function (): void {
                expect({$function}())->toBe(7);
            });
            ```

            ## Two

            ```php
            test('two', function (): void {
                expect({$function}())->toBe(7);
            });
            ```
            MD;

        $this->withProject(['tests/Doc.crucible.md' => $markdown], function (string $root): void {
            [, $outcomes] = $this->run($root, ['--filter', 'two$']);

            self::assertSame('pass', $outcomes['tests/Doc.crucible.md#two::two'] ?? null);
            self::assertArrayNotHasKey('tests/Doc.crucible.md#one::one', $outcomes);
        });
    }

    public function testTheDocumentRunsInOneWorkerUnderParallel(): void
    {
        $markdown = <<<'MD'
            # Workbook

            ## One

            ```php
            test('one', function (): void {
                $GLOBALS['workbook_parallel'] = true;
                expect(true)->toBeTrue();
            });
            ```

            ## Two

            ```php
            test('two', function (): void {
                expect(isset($GLOBALS['workbook_parallel']))->toBeTrue();
            });
            ```
            MD;

        $this->withProject(['tests/Doc.crucible.md' => $markdown], function (string $root): void {
            [, $outcomes] = $this->run($root, ['--parallel', '2']);

            self::assertSame('pass', $outcomes['tests/Doc.crucible.md#one::one'] ?? null);
            self::assertSame('pass', $outcomes['tests/Doc.crucible.md#two::two'] ?? null);
        });
    }
}
