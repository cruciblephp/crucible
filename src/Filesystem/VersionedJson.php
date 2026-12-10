<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Filesystem;

use function file_get_contents;
use function is_array;
use function is_file;
use function json_decode;

/**
 * A state file written as a JSON object with a `version` member. A
 * missing, unreadable or corrupt file, or one of another version, reads
 * as absent: the caller starts empty, and a run never fails on it.
 */
final class VersionedJson
{
    /** @return ?array<mixed> the decoded object, or null when absent in any of those ways */
    public static function read(string $file, int $version): ?array
    {
        if (!is_file($file)) {
            return null;
        }

        $contents = file_get_contents($file);

        if ($contents === false) {
            return null;
        }

        $decoded = json_decode($contents, true);

        if (!is_array($decoded) || ($decoded['version'] ?? null) !== $version) {
            return null;
        }

        return $decoded;
    }
}
