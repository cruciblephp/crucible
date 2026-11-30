<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Compat;

use LucianoPereira\Crucible\Exceptions\ConfigurationException;

use function class_alias;
use function class_exists;
use function count;
use function implode;
use function interface_exists;
use function sprintf;
use function trait_exists;

/**
 * The one rule every declared alias map loads by (D-202): a name something
 * already declared in this process is the real package's, so the map is
 * refused before any alias is made. Never masked, and never half-aliased: a
 * silent skip of some names is what D-200 refuses, because the run would then
 * answer some of a package's names with Crucible and the rest with the real
 * package, and say neither.
 */
final class AliasInstaller
{
    /**
     * @param non-empty-string                     $declaration the line crucible.php declares the map with
     * @param array<non-empty-string, class-string> $aliases     foreign name => Crucible class
     *
     * @throws ConfigurationException when a name is already declared
     */
    public static function install(string $declaration, array $aliases): void
    {
        $taken = [];

        foreach ($aliases as $name => $target) {
            if (class_exists($name, false) || interface_exists($name, false) || trait_exists($name, false)) {
                $taken[] = $name;
            }
        }

        if ($taken !== []) {
            throw new ConfigurationException(sprintf(
                '%s is declared, but %s %s already loaded in this process, so the real package answers %s. '
                . 'Crucible never masks a real package, nor answers half of its names: remove %s from crucible.php, '
                . 'or keep the package from loading before the run (a bootstrap that requires it, say).',
                $declaration,
                implode(', ', $taken),
                count($taken) === 1 ? 'is' : 'are',
                count($taken) === 1 ? 'it' : 'them',
                $declaration,
            ));
        }

        foreach ($aliases as $name => $target) {
            class_alias($target, $name);
        }
    }
}
