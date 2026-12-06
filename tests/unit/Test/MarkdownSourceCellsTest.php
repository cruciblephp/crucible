<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Tests\Test;

use LucianoPereira\Crucible\Attributes\CoversClass;
use LucianoPereira\Crucible\Framework\TestCase;
use LucianoPereira\Crucible\Test\MarkdownCell;
use LucianoPereira\Crucible\Test\MarkdownSource;

use function array_map;
use function bin2hex;
use function count;
use function explode;
use function file_put_contents;
use function implode;
use function random_bytes;
use function register_shutdown_function;
use function sys_get_temp_dir;
use function unlink;

/**
 * D-211: a `.crucible.md` document may hold several test files — a heading node with its own code
 * is one, an `@file` fence inside a heading starts another, and each compiles to its own file with
 * its own line numbers, `uses()` and prologue.
 */
#[CoversClass(MarkdownSource::class)]
final class MarkdownSourceCellsTest extends TestCase
{
    private const string FILE = '/project/tests/Cart.crucible.md';

    public function testAOneHeadingDocumentIsOneTestFileThatCompilesExactlyAsBefore(): void
    {
        $markdown = implode("\n", [
            '# Math',
            '',
            '```php',
            "test('adds', function () { expect(1 + 1)->toBe(2); });",
            '```',
            '',
            'Prose between the blocks.',
            '',
            '```php',
            "test('subtracts', function () { expect(2 - 1)->toBe(1); });",
            '```',
        ]);

        $cells = $this->cells($markdown, ['math']);

        self::assertSame(
            MarkdownSource::compile($markdown, self::FILE),
            MarkdownSource::compileCell($markdown, self::FILE, $cells[0]),
        );
    }

    public function testTwoHeadingsAreTwoTestFilesAndEachCompilesOnlyItsOwnFences(): void
    {
        $markdown = implode("\n", [
            '# Cart',        // 1
            '',              // 2
            '## Totals',     // 3
            '',              // 4
            '```php',        // 5
            "test('a', function () {});", // 6
            '```',           // 7
            '',              // 8
            '## Discounts',  // 9
            '',              // 10
            '```php',        // 11
            "test('b', function () {});", // 12
            '```',           // 13
        ]);

        $cells = $this->cells($markdown, ['totals', 'discounts']);

        $discounts = MarkdownSource::compileCell($markdown, self::FILE, $cells[1]);

        self::assertStringContainsString("test('b'", $discounts);
        self::assertStringNotContainsString("test('a'", $discounts);
        self::assertCount(count(explode("\n", $markdown)), explode("\n", $discounts));
    }

    public function testFileMarkerSplitsOneHeadingAndAnUnmarkedFenceContinuesTheOpenFile(): void
    {
        $markdown = implode("\n", [
            '## Cart',
            '',
            '```php',
            '/** @file Totals */',
            'uses(A::class);',
            "test('a', function () {});",
            '```',
            '',
            '```php',
            '/** @file Discounts */',
            "test('b', function () {});",
            '```',
            '',
            '```php',
            "test('c', function () {});",
            '```',
        ]);

        $cells = $this->cells($markdown, ['totals', 'discounts']);

        self::assertCount(2, $cells[1]->fences);
    }

    public function testDuplicateHeadingsGetAnOrdinalAndTheRootIsTop(): void
    {
        $duplicates = implode("\n", [
            '# A',
            '',
            '```php',
            "test('1', function () {});",
            '```',
            '',
            '# A',
            '',
            '```php',
            "test('2', function () {});",
            '```',
        ]);

        $this->cells($duplicates, ['a', 'a-2']);

        $this->cells("```php\ntest('1', function () {});\n```\n", ['top']);
    }

    public function testJsFencesAreTheJavaScriptSuitesAndNotPhpTestFiles(): void
    {
        $jsOnly = "# JS\n\n```js\nit('a', () => {});\n```\n";

        self::assertSame([], MarkdownSource::cellsOf($jsOnly));
        self::assertSame(['js'], MarkdownSource::fenceLanguages(self::fileWith($jsOnly)));

        $mixed = implode("\n", [
            '# Both',
            '',
            '```php',
            "test('p', function () {});",
            '```',
            '',
            '```js',
            "it('j', () => {});",
            '```',
        ]);

        $cells = $this->cells($mixed, ['both']);

        self::assertCount(1, $cells[0]->fences);
    }

    public function testADocumentationFenceIsNotATestFileAndAHeadingInsideAFenceSplitsNothing(): void
    {
        $markdown = implode("\n", [
            '# Doc',
            '',
            '```json',
            '{}',
            '```',
            '',
            '```php',
            "test('a', function () {",
            '    // # not a heading',
            '});',
            '```',
        ]);

        $this->cells($markdown, ['doc']);

        self::assertSame(['json', 'php'], MarkdownSource::fenceLanguages(self::fileWith($markdown)));
    }

    /**
     * The cells of a document, with the anchors they must carry.
     *
     * @param list<string> $anchors
     *
     * @return list<\LucianoPereira\Crucible\Test\MarkdownCell>
     */
    private function cells(string $markdown, array $anchors): array
    {
        $cells = MarkdownSource::cellsOf($markdown);

        self::assertSame($anchors, array_map(static fn(MarkdownCell $cell): string => $cell->anchor, $cells));

        return $cells;
    }

    /**
     * A real file for the readers that take a path; removed at the end of the run.
     *
     * @return non-empty-string
     */
    public static function fileWith(string $markdown): string
    {
        $file = sys_get_temp_dir() . '/crucible-cells-' . bin2hex(random_bytes(6)) . '.crucible.md';
        file_put_contents($file, $markdown);
        register_shutdown_function(static function () use ($file): void {
            @unlink($file);
        });

        return $file;
    }
}
