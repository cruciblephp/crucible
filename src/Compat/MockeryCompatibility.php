<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Compat;

use Composer\InstalledVersions;
use LucianoPereira\Crucible\Double\Mockery\InvalidCountException;
use LucianoPereira\Crucible\Double\Mockery\MockeryApi;
use LucianoPereira\Crucible\Double\Mockery\MockeryBadMethodCallException;
use LucianoPereira\Crucible\Double\Mockery\MockeryException;
use LucianoPereira\Crucible\Double\Mockery\MockeryExpectation;
use LucianoPereira\Crucible\Double\Mockery\MockeryMock;
use LucianoPereira\Crucible\Double\Mockery\MockeryPHPUnitIntegration;
use LucianoPereira\Crucible\Double\Mockery\NoMatchingExpectationException;

use function class_exists;

/**
 * The Mockery-name aliases. They load only when the configuration declares
 * ->mockeryCompatibility() (D-200), and never mask an installed package: a
 * declaration beside a loaded Mockery is refused (D-202).
 * Scope per the 2026-07-16 decision (spec/mockery-api.md): the Pest mocking
 * chapter — M2 core grammar + M3 matchers; the rest answers with named
 * errors from the aliased classes themselves.
 */
final class MockeryCompatibility
{
    private static bool $loaded = false;

    public static function mockeryIsInstalled(): bool
    {
        return class_exists(InstalledVersions::class)
            && InstalledVersions::isInstalled('mockery/mockery');
    }

    public static function isLoaded(): bool
    {
        return self::$loaded;
    }

    /**
     * Registers every alias, or throws before aliasing anything when a real
     * Mockery name is already loaded in this process (AliasInstaller). An
     * installed mockery/mockery always is: Composer's autoloader loads
     * library/Mockery.php, so the declaration beside it is refused, never
     * skipped in silence.
     *
     * @throws \LucianoPereira\Crucible\Exceptions\ConfigurationException
     */
    public static function load(): void
    {
        if (self::$loaded) {
            return;
        }

        AliasInstaller::install('->mockeryCompatibility()', self::aliases());

        self::$loaded = true;
    }

    /**
     * The one map of the Mockery names (D-200): Mockery name => the Crucible
     * class the alias answers. load() installs it; a run that finds a class
     * missing names the declaration from it.
     *
     * @return array<non-empty-string, class-string> Mockery name => Crucible class
     */
    public static function aliases(): array
    {
        return [
            'Mockery'                                          => MockeryApi::class,
            'Mockery\Expectation'                              => MockeryExpectation::class,
            'Mockery\Exception'                                => MockeryException::class,
            'Mockery\Exception\InvalidCountException'          => InvalidCountException::class,
            'Mockery\Exception\NoMatchingExpectationException' => NoMatchingExpectationException::class,
            'Mockery\Exception\BadMethodCallException'         => MockeryBadMethodCallException::class,
            'Mockery\Exception\RuntimeException'               => MockeryException::class,
            'Mockery\MockInterface'                            => MockeryMock::class,
            'Mockery\LegacyMockInterface'                      => MockeryMock::class,
            // The integration trait's name (D-066): suites use it so the
            // host settles expectations as failures — Crucible's native
            // settlement already does; the name just has to exist.
            'Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration' => MockeryPHPUnitIntegration::class,
        ];
    }
}
