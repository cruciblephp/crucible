<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Tests\Test;

use LucianoPereira\Crucible\Attributes\CoversClass;
use LucianoPereira\Crucible\Framework\TestCase;
use LucianoPereira\Crucible\Test\TestId;

/**
 * D-211: the test file inside a document is part of the id — `path#anchor::name` — and reads back
 * from the string the event stream carries, while a document with one test file keeps the id it
 * always had.
 */
#[CoversClass(TestId::class)]
final class TestIdAnchorTest extends TestCase
{
    public function testAnAnchorIsPartOfTheIdAndRoundTrips(): void
    {
        $id = new TestId('tests/Cart.crucible.md', 'adds', 'row 1', 'totals');

        self::assertSame('tests/Cart.crucible.md#totals::adds#row 1', $id->toString());

        $back = TestId::fromString($id->toString());

        self::assertNotNull($back);
        self::assertSame('tests/Cart.crucible.md', $back->file);
        self::assertSame('totals', $back->anchor);
        self::assertSame('adds', $back->name);
        self::assertSame('row 1', $back->dataset);
    }

    public function testAnIdWithoutAnAnchorIsUnchanged(): void
    {
        self::assertSame('a.php::sums#row 1', (new TestId('a.php', 'sums', 'row 1'))->toString());
        self::assertNull(TestId::fromString('a.php::sums#row 1')?->anchor);
    }

    public function testAStringNoIdCouldProduceIsNull(): void
    {
        self::assertNull(TestId::fromString('no separator'));
        self::assertNull(TestId::fromString('::name'));
        self::assertNull(TestId::fromString('#cell::name'));
        self::assertNull(TestId::fromString('a.md#::name'));
    }

    public function testAnAnchorMustBeIdSafe(): void
    {
        self::assertNull(TestId::fromString('a.md#Bad::name'));
        self::assertNull(TestId::fromString('a.md#bad_name::name'));
        self::assertNotNull(TestId::fromString('a.md#bad-name::name'));
    }
}
