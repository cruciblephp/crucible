<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Compat;

use Error;
use LucianoPereira\Crucible\Exceptions\ConfigurationException;
use LucianoPereira\Crucible\Filesystem\WorkingDirectory;

use function preg_match;
use function sprintf;

use const PHP_EOL;

/**
 * A class PHP could not find, when a declaration would have answered it
 * (D-200). The aliases load only when crucible.php declares them, so a
 * suite whose framework base class names PHPUnit's TestCase meets
 * `Class "PHPUnit\Framework\TestCase" not found` while discovery loads
 * it. Uncaught, that ends the run as a fatal with a stack trace and no
 * hint; named, it is a configuration error that says the line to add.
 *
 * The hint rides on the error PHP already threw. Nothing throws from an
 * autoloader: vendor code probes with class_exists(), which runs the
 * autoloaders and must keep answering false.
 */
final class UndeclaredName
{
    /**
     * The configuration error for $error, or null when it is not a missing
     * name a declaration answers.
     *
     * @param non-empty-string $file the file discovery was loading
     */
    public static function from(Error $error, string $file, WorkingDirectory $workingDirectory): ?ConfigurationException
    {
        $hint = self::hint($error);

        if ($hint === null) {
            return null;
        }

        return new ConfigurationException(sprintf(
            '%s, loading %s (at %s:%d).' . PHP_EOL . '%s',
            $error->getMessage(),
            $workingDirectory->relative($file),
            $workingDirectory->relative($error->getFile()),
            $error->getLine(),
            $hint,
        ), previous: $error);
    }

    /**
     * The line that says which declaration answers the missing name, or null
     * when no declaration does. Discovery raises it as a configuration error;
     * a test body that meets the same miss gets it under its own error.
     *
     * @return ?non-empty-string
     */
    public static function hint(Error $error): ?string
    {
        if (preg_match('/^(?:Class|Interface|Trait) "([^"]+)" not found$/', $error->getMessage(), $match) !== 1) {
            return null;
        }

        $declaration = self::declarationFor($match[1]);

        return $declaration === null ? null : sprintf('Crucible answers that name only when crucible.php declares %s.', $declaration);
    }

    /**
     * The declaration that answers $name, while it is not in effect.
     *
     * @return ?non-empty-string
     */
    private static function declarationFor(string $name): ?string
    {
        if (!PhpUnitCompatibility::isLoaded() && isset(PhpUnitCompatibility::aliases()[$name])) {
            return '->phpunitCompatibility()';
        }

        if (!MockeryCompatibility::isLoaded() && isset(MockeryCompatibility::aliases()[$name])) {
            return '->mockeryCompatibility()';
        }

        return null;
    }
}
