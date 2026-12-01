<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Tests\Dialect\Pest;

use LucianoPereira\Crucible\Attributes\CoversClass;
use LucianoPereira\Crucible\Dialect\Pest\MarkdownSource;
use LucianoPereira\Crucible\Framework\TestCase;

use function explode;
use function implode;
use function var_export;

/**
 * D-208: a `.crucible.md` file compiled to PHP: its `php` blocks are the code, every other line
 * is blank so each code line keeps its number, and `__DIR__` and `__FILE__` are the
 * Markdown's.
 */
#[CoversClass(MarkdownSource::class)]
final class MarkdownSourceTest extends TestCase
{
    public function testOnlyPhpBlocksAreCodeAndEveryLineKeepsItsNumber(): void
    {
        $markdown = implode("\n", [
            '# Title',                  // 1
            '',                         // 2
            '```php',                   // 3
            '<?php',                    // 4: a block's own open tag
            "it('a', fn () => 1);",     // 5
            '```',                      // 6
            '~~~text',                  // 7
            "it('no', fn () => 1);",    // 8
            '~~~',                      // 9
            '   ````php extra words',   // 10: indented, longer fence, info after the language
            '   $x = 1;',               // 11
            '````',                     // 12
            '```',                      // 13: an unclosed non-php fence runs to the end
            "it('never', fn () => 1);", // 14
        ]);

        $lines = explode("\n", MarkdownSource::compile($markdown, '/project/tests/Rows.crucible.md'));

        self::assertSame([
            '<?php',
            '',
            '',
            '',
            "it('a', fn () => 1);",
            '',
            '',
            '',
            '',
            '',
            '$x = 1;',
            '',
            '',
            '',
        ], $lines);
    }

    public function testDirAndFileAreTheMarkdowns(): void
    {
        $markdown = implode("\n", [
            '```php',
            'return [__DIR__, __FILE__, "__DIR__"];',
            '```',
        ]);

        $lines = explode("\n", MarkdownSource::compile($markdown, '/project/tests/Rows.crucible.md'));

        self::assertSame(
            'return [' . var_export('/project/tests', true) . ', ' . var_export('/project/tests/Rows.crucible.md', true) . ', "__DIR__"];',
            $lines[1],
        );
    }
}
