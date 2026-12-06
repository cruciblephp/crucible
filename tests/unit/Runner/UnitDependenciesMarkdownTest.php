<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Tests\Runner;

use LucianoPereira\Crucible\Attributes\CoversClass;
use LucianoPereira\Crucible\Configuration\Source;
use LucianoPereira\Crucible\Filesystem\WorkingDirectory;
use LucianoPereira\Crucible\Framework\TestCase;
use LucianoPereira\Crucible\Runner\Process\UnitDependencies;
use LucianoPereira\Crucible\Test\MarkdownSource;

use function bin2hex;
use function random_bytes;

/**
 * D-211: a symbol a Markdown test file declares lives in the compiled temp file, outside the
 * project. No autoloader loads it in every worker, so a unit that names it must not claim the
 * optimized discovery; the safe answer is full discovery.
 */
#[CoversClass(UnitDependencies::class)]
final class UnitDependenciesMarkdownTest extends TestCase
{
    use MarkdownProject;

    public function testAFunctionDeclaredInAMarkdownCellForcesFullDiscovery(): void
    {
        $function = 'crucible_probe_' . bin2hex(random_bytes(4));

        $this->withProject(
            ['tests/Probe.crucible.md' => "# Probe\n\n```php\nfunction {$function}(): int\n{\n    return 1;\n}\n```\n"],
            function (string $root): void {
                $compiled = MarkdownSource::compiled($root . '/tests/Probe.crucible.md');

                [, $dependencies] = UnitDependencies::observe(
                    static function () use ($compiled): void {
                        require $compiled;
                    },
                    new WorkingDirectory($root),
                    new Source(),
                );

                self::assertTrue(
                    $dependencies->fullDiscovery,
                    'a function declared by a Markdown test file is not reachable in every worker',
                );
            },
        );
    }
}
