<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Compat;

use Closure;
use FilesystemIterator;
use LucianoPereira\Crucible\Configuration\Configuration;
use LucianoPereira\Crucible\Filesystem\WorkingDirectory;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

use function array_keys;
use function file_get_contents;
use function is_array;
use function is_dir;
use function is_file;
use function is_string;
use function json_decode;
use function sort;
use function str_ends_with;
use function str_starts_with;

/**
 * What a configuration declares (D-200), and the project files those names
 * must stay out of: the one answer `crucible doctor` checks against and
 * `crucible migrate-names` rewrites from, so the two cannot disagree.
 */
final readonly class DeclaredNames
{
    /**
     * Each declaration in effect, with the map of the names it answers.
     *
     * @param Closure(string): bool $installed package presence
     *
     * @return array<non-empty-string, array<non-empty-string, class-string>> declaration => (foreign name => Crucible class)
     */
    public static function in(Configuration $configuration, Closure $installed): array
    {
        $declarations = [];

        foreach (ForeignNames::declaredIn($configuration) as $names) {
            // An installed package that loads its own names is the real one:
            // the run refuses the declaration (refused() below), and the
            // project's uses of its names are its own business.
            if ($names->installedPackageLoadsItsNames() && $installed($names->package())) {
                continue;
            }

            $declarations[$names->declaration()] = $names->aliases();
        }

        return $declarations;
    }

    /**
     * The declarations a run will refuse: declared beside an installed package
     * that loads its own names with the autoloader (D-202).
     *
     * @param Closure(string): bool $installed package presence
     *
     * @return list<ForeignNames>
     */
    public static function refused(Configuration $configuration, Closure $installed): array
    {
        $refused = [];

        foreach (ForeignNames::declaredIn($configuration) as $names) {
            if ($names->installedPackageLoadsItsNames() && $installed($names->package())) {
                $refused[] = $names;
            }
        }

        return $refused;
    }

    /**
     * The project's own PHP files: the configured suites, the source scope and
     * composer.json's autoload-dev PSR-4 directories — never vendor/.
     *
     * @return list<non-empty-string>
     */
    public static function projectFiles(Configuration $configuration, WorkingDirectory $workingDirectory): array
    {
        $directories = [];
        $files       = [];

        foreach ($configuration->testSuites as $suite) {
            $directories = [...$directories, ...$suite->directories];
            $files       = [...$files, ...$suite->files];
        }

        $directories = [...$directories, ...$configuration->source->includeDirectories, ...self::autoloadDevDirectories($workingDirectory)];
        $files       = [...$files, ...$configuration->source->includeFiles];
        $vendor      = $workingDirectory->path . '/vendor/';
        $found       = [];

        foreach ($files as $file) {
            $absolute = $workingDirectory->absolute($file);

            if (is_file($absolute)) {
                $found[$absolute] = true;
            }
        }

        foreach ($directories as $directory) {
            $absolute = $workingDirectory->absolute($directory);

            if (!is_dir($absolute)) {
                continue;
            }

            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($absolute, FilesystemIterator::SKIP_DOTS));

            foreach ($iterator as $entry) {
                if (!$entry instanceof SplFileInfo || !$entry->isFile() || !str_ends_with($entry->getFilename(), '.php')) {
                    continue;
                }

                $path = $entry->getPathname();

                if ($path !== '' && !str_starts_with($path, $vendor)) {
                    $found[$path] = true;
                }
            }
        }

        $paths = array_keys($found);
        sort($paths);

        return $paths;
    }

    /**
     * @return list<string>
     */
    private static function autoloadDevDirectories(WorkingDirectory $workingDirectory): array
    {
        $manifest = is_file($workingDirectory->path . '/composer.json')
            ? json_decode((string) file_get_contents($workingDirectory->path . '/composer.json'), true)
            : null;
        $autoload    = is_array($manifest) && is_array($manifest['autoload-dev'] ?? null) ? $manifest['autoload-dev'] : [];
        $psr4        = is_array($autoload['psr-4'] ?? null) ? $autoload['psr-4'] : [];
        $directories = [];

        foreach ($psr4 as $paths) {
            foreach ((array) $paths as $path) {
                if (is_string($path) && $path !== '') {
                    $directories[] = $path;
                }
            }
        }

        return $directories;
    }
}
