<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Tests\Dialect\Pest;

use LucianoPereira\Crucible\Attributes\CoversClass;
use LucianoPereira\Crucible\Dialect\Pest\PestBuilder;
use LucianoPereira\Crucible\Framework\TestCase;
use LucianoPereira\Crucible\Test\TestGroup;

use function basename;
use function file_put_contents;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

/**
 * D-201: a Pest test is located at its closure's first line, which is the
 * it()/test() call's in the usual shape; every data set row shares it, and
 * a body-less call has no closure to read a line from.
 */
#[CoversClass(PestBuilder::class)]
final class PestLocationTest extends TestCase
{
    /** @var list<string> */
    private array $cleanup = [];

    protected function tearDown(): void
    {
        foreach ($this->cleanup as $file) {
            @unlink($file);
        }
    }

    public function testEachTestIsLocatedAtItsClosure(): void
    {
        $group = $this->build(<<<'SOURCE'
            <?php

            \it('first', function (): void {
                \expect(1)->toBe(1);
            });

            \test('rows', function (int $n): void {
                \expect($n)->toBeInt();
            })->with([1, 2]);

            \describe('a block', function (): void {
                \it('nested', function (): void {});
            });

            \it('not written yet');
            SOURCE);

        $lines = [];

        foreach ($group->tests as $test) {
            $lines[$test->id->name . ($test->id->dataset === null ? '' : '#' . $test->id->dataset)] = $test->line;
        }

        self::assertSame([
            'it first'            => 3,
            'rows#0'              => 7,
            'rows#1'              => 7,
            'a block > it nested' => 12,
            'it not written yet'  => null,
        ], $lines);
    }

    private function build(string $source): TestGroup
    {
        $file = tempnam(sys_get_temp_dir(), 'crucible-pest-location-');

        if ($file === false) {
            self::fail('Cannot create a temp file.');
        }

        file_put_contents($file, $source);
        $this->cleanup[] = $file;

        $relative = basename($file);

        if ($relative === '') {
            self::fail('tempnam() produced a path with no basename.');
        }

        return (new PestBuilder())->build($file, $relative);
    }
}
