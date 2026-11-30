<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Compat;

use LucianoPereira\Crucible\Configuration\Configuration;
use LucianoPereira\Crucible\Coverage\CacheManifest;
use LucianoPereira\Crucible\Filesystem\AtomicFile;

use function array_map;
use function file_get_contents;
use function is_dir;
use function is_file;
use function json_encode;
use function ksort;
use function mkdir;
use function sort;

use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;

/**
 * `declared-names.json` in the cache directory: the foreign names crucible.php
 * declares, as data a tool outside the run reads without running Crucible's
 * code (D-205). PHPStan cannot read crucible.php; it can read this. Written by
 * every run before its checks, so a check in the same run reads this run's
 * declarations. spec/cache-formats.md is the contract.
 */
final class DeclaredNamesFile
{
    public const int VERSION = 1;

    public const string FILE = 'declared-names.json';

    /**
     * Writes the declarations, only when they changed, so a reader that tracks
     * the file (PHPStan's result cache) re-reads it only then.
     *
     * @param non-empty-string $directory absolute cache directory
     */
    public static function write(string $directory, Configuration $configuration): void
    {
        $declared = array_map(static fn(ForeignNames $names): string => $names->value, ForeignNames::declaredIn($configuration));
        sort($declared);

        // Every declaration's map, declared or not: a reader names the
        // Crucible class to import for a declared name, and the declaration
        // to add for an undeclared one, without running Crucible's code.
        $names = [];

        foreach (ForeignNames::cases() as $foreign) {
            $map = $foreign->aliases();
            ksort($map);

            $names[$foreign->value] = ['declaration' => $foreign->declaration(), 'aliases' => $map];
        }

        ksort($names);

        $json = json_encode(['version' => self::VERSION, 'declared' => $declared, 'names' => $names], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
        $file = $directory . '/' . self::FILE;

        if (is_file($file) && file_get_contents($file) === $json) {
            return;
        }

        if (!is_dir($directory) && !@mkdir($directory, 0o777, true) && !is_dir($directory)) {
            return;
        }

        if (AtomicFile::write($file, $json)) {
            CacheManifest::record($directory, self::FILE, self::VERSION);
        }
    }
}
