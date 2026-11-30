<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Tests\Compat;

use LucianoPereira\Crucible\Attributes\CoversClass;
use LucianoPereira\Crucible\Compat\AliasInstaller;
use LucianoPereira\Crucible\Compat\ForeignNames;
use LucianoPereira\Crucible\Configuration\Crucible;
use LucianoPereira\Crucible\Exceptions\ConfigurationException;
use LucianoPereira\Crucible\Framework\TestCase;
use stdClass;

use function class_exists;
use function uniqid;

/**
 * The one rule a declared alias map loads by (D-202): a name already declared
 * in the process is the real package's, so the whole map is refused before
 * any alias is made. Mockery's map skipped such a name in silence before.
 */
#[CoversClass(AliasInstaller::class)]
#[CoversClass(ForeignNames::class)]
final class AliasInstallerTest extends TestCase
{
    public function testAMapWithNoNameTakenIsInstalled(): void
    {
        $name = 'CrucibleProbe\\Free' . uniqid();

        AliasInstaller::install('->probeCompatibility()', [$name => stdClass::class]);

        self::assertTrue(class_exists($name, false));
    }

    public function testANameAlreadyDeclaredRefusesTheWholeMap(): void
    {
        $free = 'CrucibleProbe\\Free' . uniqid();

        try {
            AliasInstaller::install('->probeCompatibility()', [$free => stdClass::class, 'stdClass' => self::class]);
            self::fail('A map with a name already declared was installed.');
        } catch (ConfigurationException $e) {
            self::assertStringContainsString('->probeCompatibility() is declared, but stdClass is already loaded in this process', $e->getMessage());
            self::assertStringContainsString('remove ->probeCompatibility() from crucible.php', $e->getMessage());
        }

        self::assertFalse(class_exists($free, false), 'No alias is made before the refusal: nothing is half-aliased.');
    }

    public function testEachDeclarationIsOneCase(): void
    {
        self::assertSame([], ForeignNames::declaredIn(Crucible::configure()->build()));
        self::assertSame(
            [ForeignNames::Mockery, ForeignNames::PhpUnit],
            ForeignNames::declaredIn(Crucible::configure()->phpunitCompatibility()->mockeryCompatibility()->build()),
        );
        self::assertSame('->mockeryCompatibility()', ForeignNames::Mockery->declaration());
        self::assertArrayHasKey(\PHPUnit\Framework\TestCase::class, ForeignNames::PhpUnit->aliases());
        self::assertArrayHasKey('Mockery', ForeignNames::Mockery->aliases());
    }
}
