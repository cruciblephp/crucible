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

/**
 * Another package's names that Crucible answers, each only when crucible.php
 * declares it (D-200, D-202). One case per declaration: what it is called in
 * crucible.php and in the run's messages, the names it answers, and whether
 * those names are loaded in this process. Every reader asks here, so a new
 * declaration is one case, not a branch in each reader.
 */
enum ForeignNames: string
{
    case PhpUnit = 'phpunit';
    case Mockery = 'mockery';

    /**
     * The declarations crucible.php makes, in the order their aliases load:
     * Mockery's before PHPUnit's, as ProcessSetup has always loaded them.
     *
     * @return list<self>
     */
    public static function declaredIn(Configuration $configuration): array
    {
        $declared = [];

        foreach ([self::Mockery, self::PhpUnit] as $names) {
            if ($names->isDeclaredIn($configuration)) {
                $declared[] = $names;
            }
        }

        return $declared;
    }

    public function isDeclaredIn(Configuration $configuration): bool
    {
        return match ($this) {
            self::PhpUnit => $configuration->phpunitCompatibility,
            self::Mockery => $configuration->mockeryCompatibility,
        };
    }

    /**
     * The line crucible.php declares it with.
     *
     * @return non-empty-string
     */
    public function declaration(): string
    {
        return match ($this) {
            self::PhpUnit => '->phpunitCompatibility()',
            self::Mockery => '->mockeryCompatibility()',
        };
    }

    /**
     * The package the names belong to, as a reader knows it.
     *
     * @return non-empty-string
     */
    public function label(): string
    {
        return match ($this) {
            self::PhpUnit => 'PHPUnit',
            self::Mockery => 'Mockery',
        };
    }

    /**
     * The Composer package whose names these are.
     *
     * @return non-empty-string
     */
    public function package(): string
    {
        return match ($this) {
            self::PhpUnit => 'phpunit/phpunit',
            self::Mockery => 'mockery/mockery',
        };
    }

    /**
     * The one map of the names it answers: foreign name => Crucible class.
     *
     * @return array<non-empty-string, class-string>
     */
    public function aliases(): array
    {
        return match ($this) {
            self::PhpUnit => PhpUnitCompatibility::aliases(),
            self::Mockery => MockeryCompatibility::aliases(),
        };
    }

    /**
     * Whether the installed package loads its own names with Composer's
     * autoloader, so a declaration beside it always meets them loaded and is
     * refused. mockery/mockery lists library/Mockery.php under `files`;
     * phpunit/phpunit's `files` entry declares functions only, so its classes
     * load later and migration mode can alias first (D-019).
     */
    public function installedPackageLoadsItsNames(): bool
    {
        return $this === self::Mockery;
    }

    /** Whether its aliases are installed in this process. */
    public function isLoaded(): bool
    {
        return match ($this) {
            self::PhpUnit => PhpUnitCompatibility::isLoaded(),
            self::Mockery => MockeryCompatibility::isLoaded(),
        };
    }

    /**
     * Installs its aliases, or refuses before installing any (AliasInstaller).
     *
     * @throws \LucianoPereira\Crucible\Exceptions\ConfigurationException
     */
    public function load(): void
    {
        match ($this) {
            self::PhpUnit => PhpUnitCompatibility::load(),
            self::Mockery => MockeryCompatibility::load(),
        };
    }
}
