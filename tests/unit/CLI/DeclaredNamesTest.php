<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Tests\CLI;

use LucianoPereira\Crucible\Attributes\CoversClass;
use LucianoPereira\Crucible\Compat\UndeclaredName;
use LucianoPereira\Crucible\Framework\TestCase;
use LucianoPereira\Crucible\Runner\ProcessSetup;

use function chmod;
use function dirname;
use function fclose;
use function file_put_contents;
use function getenv;
use function is_dir;
use function is_file;
use function is_resource;
use function is_string;
use function mkdir;
use function proc_close;
use function proc_open;
use function realpath;
use function rmdir;
use function scandir;
use function str_replace;
use function stream_get_contents;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;

use const PHP_BINARY;

/**
 * D-200: a foreign name is answered only when crucible.php declares it. The
 * project has no phpunit/phpunit and no mockery/mockery, which is the case
 * the aliases used to switch on by themselves. Undeclared, a file that needs
 * one of their names stops discovery with a configuration error that says
 * the line to add; declared, the same suite runs.
 */
#[CoversClass(ProcessSetup::class)]
#[CoversClass(UndeclaredName::class)]
final class DeclaredNamesTest extends TestCase
{
    /** @var non-empty-string */
    private string $project = '.';

    protected function setUp(): void
    {
        $root = sys_get_temp_dir() . '/crucible-declared-names-' . uniqid();

        mkdir($root . '/tests', 0o777, true);
        mkdir($root . '/support', 0o777, true);

        $real          = realpath($root);
        $this->project = $real === false ? $root : $real;
    }

    protected function tearDown(): void
    {
        $this->remove($this->project);
    }

    public function testAnUndeclaredPhpUnitNameIsAConfigurationError(): void
    {
        $this->configure('');
        $this->writePhpUnitStyleTest();

        [$exit, $stdout, $stderr] = $this->crucible();

        self::assertSame(2, $exit, 'Discovery could not proceed, which is exit 2. stdout: ' . $stdout . ' stderr: ' . $stderr);
        self::assertStringContainsString('Class "PHPUnit\Framework\TestCase" not found, loading tests/ExampleTest.php (at tests/ExampleTest.php:5).', $stdout);
        self::assertStringContainsString('Crucible answers that name only when crucible.php declares ->phpunitCompatibility().', $stdout);
        self::assertStringNotContainsString('The run ended while loading', $stderr, 'The error was reported, so the shutdown note must not follow it.');
    }

    /** Laravel's shape: the project's file is fine; the framework base class it names asks for PHPUnit's TestCase. */
    public function testAFrameworkBaseClassIsNamedWithTheFileThatLoadedIt(): void
    {
        $this->configure('');
        $this->writeFrameworkShapedTest();

        [$exit, $stdout] = $this->crucible();

        self::assertSame(2, $exit, $stdout);
        self::assertStringContainsString('Class "PHPUnit\Framework\TestCase" not found, loading tests/Shape.pest.php (at support/Base.php:', $stdout);
        self::assertStringContainsString('declares ->phpunitCompatibility().', $stdout);
    }

    public function testAnUndeclaredMockeryNameNamesItsOwnDeclaration(): void
    {
        $this->configure('');
        file_put_contents($this->project . '/tests/MockeryShapedTest.php', <<<'PHP'
            <?php

            declare(strict_types=1);

            use LucianoPereira\Crucible\Framework\TestCase;

            final class MockeryShapedTest extends TestCase implements \Mockery\MockInterface
            {
                public function testNothing(): void
                {
                    self::assertTrue(true);
                }
            }
            PHP);

        [$exit, $stdout] = $this->crucible();

        self::assertSame(2, $exit, $stdout);
        self::assertStringContainsString('Interface "Mockery\MockInterface" not found', $stdout);
        self::assertStringContainsString('declares ->mockeryCompatibility().', $stdout);
    }

    public function testDeclaredTheSameSuiteRuns(): void
    {
        $this->configure('->phpunitCompatibility()');
        $this->writePhpUnitStyleTest();
        $this->writeFrameworkShapedTest();

        [$exit, $stdout, $stderr] = $this->crucible();

        self::assertSame(0, $exit, 'stdout: ' . $stdout . ' stderr: ' . $stderr);
        self::assertStringContainsString('Tests: 2. Passed: 2,', $stdout);
        self::assertStringContainsString('Aliased: PHPUnit names, answered by Crucible (->phpunitCompatibility())', $stdout, 'The header says whose names Crucible answers.');
    }

    public function testBothDeclarationsAreNamedInTheHeader(): void
    {
        $this->configure('->phpunitCompatibility()->mockeryCompatibility()');
        $this->writePhpUnitStyleTest();

        [$exit, $stdout] = $this->crucible();

        self::assertSame(0, $exit, $stdout);
        self::assertStringContainsString('Aliased: PHPUnit and Mockery names, answered by Crucible (->phpunitCompatibility(), ->mockeryCompatibility())', $stdout);
    }

    public function testASuiteOnCruciblesOwnNamesHasNoAliasedLine(): void
    {
        $this->configure('');
        file_put_contents($this->project . '/tests/OwnNamesTest.php', <<<'SOURCE'
            <?php

            declare(strict_types=1);

            use LucianoPereira\Crucible\Framework\TestCase;

            final class OwnNamesTest extends TestCase
            {
                public function testItRuns(): void
                {
                    self::assertTrue(true);
                }
            }
            SOURCE);

        [$exit, $stdout] = $this->crucible();

        self::assertSame(0, $exit, $stdout);
        self::assertStringNotContainsString('Aliased:', $stdout);
    }

    /**
     * The same miss inside a test body, after discovery: the test errors, and its error
     * carries the line to add, as discovery's does.
     */
    public function testAMissInsideATestBodyNamesItsDeclaration(): void
    {
        $this->configure('');
        file_put_contents($this->project . '/tests/BodyMissTest.php', <<<'SOURCE'
            <?php

            declare(strict_types=1);

            use LucianoPereira\Crucible\Framework\TestCase;

            final class BodyMissTest extends TestCase
            {
                public function testMockery(): void
                {
                    \Mockery::mock(\stdClass::class);
                }

                public function testPhpUnit(): void
                {
                    new \PHPUnit\Framework\Constraint\LogicalNot(null);
                }
            }
            SOURCE);

        [$exit, $stdout] = $this->crucible();

        self::assertSame(2, $exit, 'Both tests error: ' . $stdout);
        self::assertStringContainsString("Class \"Mockery\" not found\nCrucible answers that name only when crucible.php declares ->mockeryCompatibility().", $stdout);
        self::assertStringContainsString("Class \"PHPUnit\\Framework\\Constraint\\LogicalNot\" not found\nCrucible answers that name only when crucible.php declares ->phpunitCompatibility().", $stdout);
    }

    /** A name no declaration answers is not this rule's to explain: PHP's own fatal stands. */
    public function testAnUnrelatedMissingClassIsLeftToPhp(): void
    {
        $this->configure('');
        file_put_contents($this->project . '/tests/ElsewhereTest.php', <<<'PHP'
            <?php

            declare(strict_types=1);

            final class ElsewhereTest extends \Somewhere\Else\TestCase
            {
            }
            PHP);

        [$exit, $stdout, $stderr] = $this->crucible();

        self::assertNotSame(0, $exit);
        self::assertStringNotContainsString('Crucible answers that name', $stdout . $stderr);
        self::assertStringContainsString('Class "Somewhere\Else\TestCase" not found', $stdout . $stderr);
    }

    private function configure(string $declaration): void
    {
        file_put_contents($this->project . '/crucible.php', <<<PHP
            <?php

            declare(strict_types=1);

            use LucianoPereira\\Crucible\\Configuration\\Crucible;

            return Crucible::configure()
                ->bootstrap('bootstrap.php')
                ->testSuite('unit', 'tests')
                {$declaration};
            PHP);

        // Stands where Composer's autoload-dev would: the base class loads on first use.
        file_put_contents($this->project . '/bootstrap.php', <<<'PHP'
            <?php

            spl_autoload_register(static function (string $class): void {
                if ($class === 'Probe\Base') {
                    require __DIR__ . '/support/Base.php';
                }
            });
            PHP);
    }

    private function writePhpUnitStyleTest(): void
    {
        file_put_contents($this->project . '/tests/ExampleTest.php', <<<'SOURCE'
            <?php

            declare(strict_types=1);

            final class ExampleTest extends \PHPUnit\Framework\TestCase
            {
                public function testItRuns(): void
                {
                    self::assertTrue(true);
                }
            }
            SOURCE);
    }

    private function writeFrameworkShapedTest(): void
    {
        file_put_contents($this->project . '/support/Base.php', <<<'SOURCE'
            <?php

            declare(strict_types=1);

            namespace Probe;

            abstract class Base extends \PHPUnit\Framework\TestCase
            {
            }
            SOURCE);

        file_put_contents($this->project . '/tests/Shape.pest.php', <<<'PHP'
            <?php

            declare(strict_types=1);

            uses(Probe\Base::class);

            it('runs on a framework base class', function () {
                expect(true)->toBeTrue();
            });
            PHP);
    }

    /**
     * @return array{int, string, string}
     */
    private function crucible(): array
    {
        $process = proc_open(
            [PHP_BINARY, dirname(__DIR__, 3) . '/crucible'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $this->project,
            ['NO_COLOR' => '1', 'TERM' => 'dumb', 'PATH' => (string) getenv('PATH')],
        );

        if (!is_resource($process)) {
            self::fail('crucible could not be started.');
        }

        $stdout = str_replace("\r\n", "\n", (string) stream_get_contents($pipes[1]));
        $stderr = str_replace("\r\n", "\n", (string) stream_get_contents($pipes[2]));
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $stdout, $stderr];
    }

    private function remove(string $path): void
    {
        if (!is_dir($path)) {
            if (is_file($path)) {
                chmod($path, 0o666);
                unlink($path);
            }

            return;
        }

        foreach ((array) scandir($path) as $entry) {
            if ($entry !== '.' && $entry !== '..' && is_string($entry)) {
                $this->remove($path . '/' . $entry);
            }
        }

        rmdir($path);
    }
}
