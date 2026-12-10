<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Tests\Support;

use function chmod;
use function is_dir;
use function is_file;
use function is_link;
use function is_string;
use function rmdir;
use function scandir;
use function unlink;

use const PHP_OS_FAMILY;

/**
 * Removes what a test wrote under the system temporary directory: a file,
 * a link, or a whole tree. A path that does not exist is already removed.
 *
 * ⚠ A link is removed itself, never followed. is_dir() answers for a
 * link's target, so a walk that asked it first would descend into a
 * linked directory and delete what the test only pointed at.
 *
 * Not silenced: a cleanup that fails leaves files behind on every run,
 * and the warning is how that is noticed.
 */
final class TemporaryTree
{
    public static function remove(string $path): void
    {
        if (is_link($path)) {
            // Windows removes a link to a directory as a directory.
            PHP_OS_FAMILY === 'Windows' && is_dir($path) ? rmdir($path) : unlink($path);

            return;
        }

        if (is_file($path)) {
            // Git leaves its objects read-only, which Windows will not
            // unlink until told otherwise.
            chmod($path, 0o666);
            unlink($path);

            return;
        }

        if (!is_dir($path)) {
            return;
        }

        foreach ((array) scandir($path) as $entry) {
            if (is_string($entry) && $entry !== '.' && $entry !== '..') {
                self::remove($path . '/' . $entry);
            }
        }

        rmdir($path);
    }
}
