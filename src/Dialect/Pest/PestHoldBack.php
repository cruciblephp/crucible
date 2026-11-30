<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Dialect\Pest;

use function array_intersect;
use function array_keys;
use function array_values;
use function file_get_contents;
use function is_array;
use function is_file;
use function is_string;
use function json_decode;
use function realpath;
use function str_replace;
use function str_starts_with;

/**
 * Keeps real Pest's function files out of Crucible's process, and holds its
 * plugins' files back until Crucible's vocabulary is declared (D-203).
 *
 * Pest's surface is global functions, declared by Composer's `files` autoload
 * the moment `vendor/autoload.php` runs, and PHP has no `function_alias()`
 * (D-111). So the `crucible` script calls mark() before it requires the
 * autoloader: every `files` entry of Pest's family is marked as loaded in
 * Composer's own guard, `$GLOBALS['__composer_autoload_files']`, which
 * Composer checks before it includes a file. Rector marks PHPStan's bootstrap
 * the same way. Every class stays autoloadable.
 *
 * Pest's family is pestphp/pest, pestphp/pest-plugin, and every package that
 * requires one of them, at any depth, never the root package. A plugin's file
 * may call expect()->extend() while it loads, so release() includes the
 * plugins' files, in Composer's order, once Crucible's expect() exists. Pest's
 * own files are never included: their functions are the ones Crucible's
 * vocabulary declares.
 *
 * Loaded by path before any autoloader exists, so it uses nothing but PHP.
 */
final class PestHoldBack
{
    /** @var array<string, string> hash => file, in Composer's order */
    private static array $held = [];

    private static string $pest = '';

    private static bool $released = false;

    /** Marks Pest's family as loaded in Composer's guard. Call before the autoloader runs. */
    public static function mark(string $vendor): void
    {
        $installed = is_file($vendor . '/composer/installed.json')
            ? json_decode((string) file_get_contents($vendor . '/composer/installed.json'), true)
            : null;
        $files = is_file($vendor . '/composer/autoload_files.php') ? include $vendor . '/composer/autoload_files.php' : null;

        if (!is_array($installed) || !is_array($files)) {
            return;
        }

        $packages = is_array($installed['packages'] ?? null) ? $installed['packages'] : $installed;
        $paths    = self::installPaths($packages, $vendor);
        $family   = self::family($packages);

        foreach ($files as $hash => $file) {
            $real = is_string($file) ? realpath($file) : false;

            if (!is_string($hash) || $real === false) {
                continue;
            }

            $normalized = self::slashes($real);

            foreach ($family as $name) {
                if (isset($paths[$name]) && str_starts_with($normalized, $paths[$name] . '/')) {
                    self::$held[$hash] = $real;

                    break;
                }
            }
        }

        self::$pest = $paths['pestphp/pest'] ?? '';

        /** @var array<string, bool> $marked */
        $marked = is_array($GLOBALS['__composer_autoload_files'] ?? null) ? $GLOBALS['__composer_autoload_files'] : [];

        foreach (array_keys(self::$held) as $hash) {
            $marked[$hash] = true;
        }

        $GLOBALS['__composer_autoload_files'] = $marked;
    }

    /**
     * Includes the plugins' held-back files, in Composer's order, once. Call
     * after Crucible's vocabulary is declared. Pest's own files stay out.
     */
    public static function release(): void
    {
        if (self::$released) {
            return;
        }

        self::$released = true;

        foreach (self::$held as $file) {
            if (self::$pest !== '' && str_starts_with(self::slashes($file), self::$pest . '/')) {
                continue;
            }

            require_once $file;
        }
    }

    /**
     * The files mark() held back, in Composer's order.
     *
     * @return list<string>
     */
    public static function held(): array
    {
        return array_values(self::$held);
    }

    /**
     * pestphp/pest, pestphp/pest-plugin, and every package that requires one of
     * them, at any depth. installed.json never lists the root package.
     *
     * @param array<mixed> $packages installed.json's package entries
     *
     * @return list<string>
     */
    public static function family(array $packages): array
    {
        $requires = [];

        foreach ($packages as $package) {
            if (is_array($package) && is_string($package['name'] ?? null)) {
                $requires[$package['name']] = is_array($package['require'] ?? null) ? array_keys($package['require']) : [];
            }
        }

        $family = ['pestphp/pest' => true, 'pestphp/pest-plugin' => true];

        do {
            $grew = false;

            foreach ($requires as $name => $needs) {
                if (!isset($family[$name]) && array_intersect($needs, array_keys($family)) !== []) {
                    $family[$name] = true;
                    $grew          = true;
                }
            }
        } while ($grew);

        return array_keys($family);
    }

    /**
     * @param array<mixed> $packages
     *
     * @return array<string, string> package => real install path
     */
    private static function installPaths(array $packages, string $vendor): array
    {
        $paths = [];

        foreach ($packages as $package) {
            if (!is_array($package) || !is_string($package['name'] ?? null) || !is_string($package['install-path'] ?? null)) {
                continue;
            }

            $real = realpath($vendor . '/composer/' . $package['install-path']);

            if ($real !== false) {
                $paths[$package['name']] = self::slashes($real);
            }
        }

        return $paths;
    }

    /** A path with forward slashes, for the prefix comparisons Windows' realpath would break. */
    private static function slashes(string $path): string
    {
        return str_replace('\\', '/', $path);
    }
}
