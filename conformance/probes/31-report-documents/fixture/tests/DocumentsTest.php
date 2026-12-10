<?php

declare(strict_types=1);

use Alpha\Shapes;
use Beta\Other;
use Beta\Promoted;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../src/Alpha/Shapes.php';
require_once __DIR__ . '/../src/Beta/Other.php';
require_once __DIR__ . '/../src/Beta/Promoted.php';

final class DocumentsTest extends TestCase
{
    public function testEachShapeOnce(): void
    {
        $into   = [];
        $shapes = Shapes::make($into);

        self::assertSame(0, $shapes->plain());
        self::assertSame(3, $shapes->typed(1, null, 1, 2.5));
        self::assertSame(1, $shapes->half(true, false));
        self::assertSame(1, $shapes->twoFifths(true));
        self::assertSame(1, $shapes->threeEighths(true));
        self::assertSame(1, $shapes->oneLine());
        self::assertSame('yes', (new Other())->covered());
        self::assertSame(1, (new Promoted(1))->a);
    }
}
