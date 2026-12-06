<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Tests\Configuration;

use LucianoPereira\Crucible\Attributes\CoversClass;
use LucianoPereira\Crucible\Configuration\Builder;
use LucianoPereira\Crucible\Configuration\Crucible;
use LucianoPereira\Crucible\Framework\TestCase;

/**
 * D-212: the JavaScript tier is a JavaScript suite run by any Vitest-compatible binary;
 * `->vitest()` is the historical spelling and keeps the name `vitest`.
 */
#[CoversClass(Builder::class)]
final class JavaScriptSuiteTest extends TestCase
{
    public function testTheSuiteTakesItsNameFromTheCallAndTheBinaryItWasGiven(): void
    {
        $cases = [
            'javascript' => Crucible::configure()->javascript(binary: 'scripts/vc-test')->build(),
            'vitest'     => Crucible::configure()->vitest(binary: 'scripts/vc-test')->build(),
        ];

        foreach ($cases as $name => $configuration) {
            self::assertCount(1, $configuration->vitest);
            self::assertSame($name, $configuration->vitest[0]->name);
            self::assertSame('scripts/vc-test', $configuration->vitest[0]->binary);
            self::assertSame('.', $configuration->vitest[0]->directory);
        }
    }
}
