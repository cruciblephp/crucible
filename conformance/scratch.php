<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

/**
 * Removes a script's scratch directory and all it holds, so a conformance
 * run leaves nothing in the system temp directory. Shared by every script
 * that makes one.
 *
 * A link is removed, never followed: is_dir() answers for a link's
 * target, and following one would empty a directory outside the scratch.
 * A failure is not silenced; a scratch that cannot be removed is worth
 * hearing about.
 */
function remove_tree(string $path): void
{
    if (\is_link($path)) {
        \PHP_OS_FAMILY === 'Windows' && \is_dir($path) ? \rmdir($path) : \unlink($path);

        return;
    }

    if (\is_file($path)) {
        \unlink($path);

        return;
    }

    if (!\is_dir($path)) {
        return;
    }

    foreach ((array) \scandir($path) as $entry) {
        if (\is_string($entry) && $entry !== '.' && $entry !== '..') {
            \remove_tree($path . '/' . $entry);
        }
    }

    \rmdir($path);
}
