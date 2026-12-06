<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Tests\Test;

use LucianoPereira\Crucible\Framework\TestCase;
use LucianoPereira\Crucible\Test\MarkdownSource;

use function bin2hex;
use function file_put_contents;
use function is_dir;
use function is_file;
use function mkdir;
use function random_bytes;
use function sys_get_temp_dir;
use function time;
use function touch;
use function unlink;

use const DIRECTORY_SEPARATOR;

/**
 * D-208/D-211: the compiled Markdown cache is content-addressed and reused, so it needs a
 * bound; the first compile of a process removes what is older than the TTL and keeps the rest.
 */
final class MarkdownCacheTest extends TestCase
{
    public function testPruningRemovesOldCompiledFilesAndKeepsFreshOnes(): void
    {
        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . MarkdownSource::CACHE;

        if (!is_dir($directory)) {
            mkdir($directory, 0o777, true);
        }

        $old = $directory . DIRECTORY_SEPARATOR . 'prune-old-' . bin2hex(random_bytes(4)) . '.php';
        $new = $directory . DIRECTORY_SEPARATOR . 'prune-new-' . bin2hex(random_bytes(4)) . '.php';

        file_put_contents($old, '<?php');
        file_put_contents($new, '<?php');
        touch($old, time() - 120);

        try {
            MarkdownSource::prune(60);

            self::assertFalse(is_file($old), 'a compiled file older than the TTL is removed');
            self::assertTrue(is_file($new), 'a fresh compiled file survives');
        } finally {
            @unlink($old);
            @unlink($new);
        }
    }
}
