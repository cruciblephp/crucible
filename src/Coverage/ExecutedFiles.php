<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Coverage;

use function array_filter;
use function array_values;
use function is_array;
use function is_int;
use function is_string;

/**
 * What each test executed, read back from decoded JSON — a worker
 * artifact or the impact map. Every entry is validated on the way in
 * rather than assumed, since the file is a file on disk like any other;
 * an entry that does not fit is dropped.
 */
final class ExecutedFiles
{
    /**
     * @param bool $keepEmpty keep a file none of whose lines survived, as an empty list
     *
     * @return array<string, array<string, list<int>>> test id => file => executed lines
     */
    public static function lines(mixed $decoded, bool $keepEmpty): array
    {
        $tests = [];

        foreach (is_array($decoded) ? $decoded : [] as $testId => $files) {
            if (!is_string($testId) || !is_array($files)) {
                continue;
            }

            $perFile = [];

            foreach ($files as $file => $lines) {
                if (!is_string($file) || $file === '' || !is_array($lines)) {
                    continue;
                }

                $executed = array_values(array_filter($lines, is_int(...)));

                if ($executed !== [] || $keepEmpty) {
                    $perFile[$file] = $executed;
                }
            }

            $tests[$testId] = $perFile;
        }

        return $tests;
    }

    /** @return array<string, list<string>> test id => test-directory files it executed outside the source scope */
    public static function loaded(mixed $decoded): array
    {
        $loaded = [];

        foreach (is_array($decoded) ? $decoded : [] as $testId => $files) {
            if (is_string($testId) && is_array($files)) {
                $loaded[$testId] = array_values(array_filter($files, static fn(mixed $file): bool => is_string($file) && $file !== ''));
            }
        }

        return $loaded;
    }
}
