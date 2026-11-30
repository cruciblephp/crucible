<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Tests\CLI\Commands;

use LucianoPereira\Crucible\Attributes\CoversClass;
use LucianoPereira\Crucible\CLI\Commands\DoctorCommand;
use LucianoPereira\Crucible\Console\Runtime\Runtime;
use LucianoPereira\Crucible\Console\Terminal\FakeTerminal;
use LucianoPereira\Crucible\Filesystem\WorkingDirectory;
use LucianoPereira\Crucible\Framework\TestCase;

use function dirname;
use function file_exists;
use function file_put_contents;
use function in_array;
use function is_dir;
use function mkdir;
use function rmdir;
use function scandir;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;

#[CoversClass(DoctorCommand::class)]
final class DoctorCommandTest extends TestCase
{
    /** @var non-empty-string */
    private string $dir;

    protected function setUp(): void
    {
        Runtime::setTerminal(new FakeTerminal(interactive: false));

        $this->dir = sys_get_temp_dir() . '/crucible-doctor-' . uniqid();

        mkdir($this->dir . '/vendor/bin', 0o777, true);
        mkdir($this->dir . '/vendor/cruciblephp/crucible/phpstan', 0o777, true);
        file_put_contents($this->dir . '/vendor/bin/crucible', '');
        file_put_contents($this->dir . '/crucible.php', '<?php return null;');
        file_put_contents($this->dir . '/vendor/cruciblephp/crucible/phpstan/extension.neon', '');
    }

    protected function tearDown(): void
    {
        $this->remove($this->dir);
    }

    public function testACleanProjectHasNoProblems(): void
    {
        [$exit, $output] = $this->doctor([]);

        self::assertSame(0, $exit);
        self::assertStringContainsString('0 problems, 0 warnings', $output);
        self::assertStringContainsString('crucible.php is present', $output);
    }

    public function testADuplicatePhpUnitExtensionIsAProblem(): void
    {
        [$exit, $output] = $this->doctor(['phpstan/phpstan-phpunit', 'pestphp/pest-plugin-phpstan']);

        self::assertSame(1, $exit);
        self::assertStringContainsString('phpstan/phpstan-phpunit duplicates', $output);
        self::assertStringContainsString('pestphp/pest-plugin-phpstan duplicates', $output);
    }

    public function testPhpStanPhpUnitIsACompanionInMigrationMode(): void
    {
        [$exit, $output] = $this->doctor(['phpunit/phpunit', 'phpstan/phpstan-phpunit']);

        self::assertSame(0, $exit);
        self::assertStringContainsString('companion for the real PHPUnit assertions', $output);
        self::assertStringNotContainsString('duplicates Crucible', $output);
    }

    public function testLaravelIsNotToldToRemovePhpUnit(): void
    {
        [$exit, $output] = $this->doctor(['laravel/framework', 'phpunit/phpunit']);

        self::assertSame(0, $exit);
        self::assertStringContainsString('because Laravel/testbench requires it', $output);
        self::assertStringContainsString('->phpunitCompatibility()', $output);
        self::assertStringNotContainsString('Remove it for the drop-in aliases', $output);
    }

    public function testTheTestbenchMetaPackageIsAWarning(): void
    {
        [$exit, $output] = $this->doctor(['orchestra/testbench']);

        self::assertSame(0, $exit);
        self::assertStringContainsString('orchestra/testbench-core', $output);
        self::assertStringContainsString('0 problems, 1 warning', $output);
    }

    public function testTheExtensionIncludedTwiceIsAProblem(): void
    {
        file_put_contents($this->dir . '/phpstan.neon', "includes:\n    - vendor/cruciblephp/crucible/phpstan/extension.neon\n");

        [$exit, $output] = $this->doctor(['phpstan/extension-installer']);

        self::assertSame(1, $exit);
        self::assertStringContainsString('PHPStan refuses a file included twice', $output);
    }

    public function testAComposerDiscoveryOptOutIsAProblem(): void
    {
        file_put_contents($this->dir . '/composer.json', '{"extra":{"laravel":{"dont-discover":["cruciblephp/crucible"]}}}');

        [$exit, $output] = $this->doctor(['laravel/framework']);

        self::assertSame(1, $exit);
        self::assertStringContainsString('disables package discovery', $output);
    }

    /** D-200: the declaration serves vendor code; the project's own file names Crucible's class. */
    public function testAProjectFileNamingADeclaredNameIsAProblem(): void
    {
        $this->configure('->phpunitCompatibility()');
        $this->write('tests/FooTest.php', "<?php\n\ndeclare(strict_types=1);\n\nuse PHPUnit\\Framework\\TestCase;\n\nfinal class FooTest extends TestCase {}\n");

        [$exit, $output] = $this->doctor([]);

        self::assertSame(1, $exit, $output);
        self::assertStringContainsString(
            'tests/FooTest.php:5 names PHPUnit\Framework\TestCase, which ->phpunitCompatibility() answers for vendor code only — import LucianoPereira\Crucible\Framework\TestCase.',
            $output,
        );
    }

    public function testAGroupImportOfDeclaredNamesIsAProblem(): void
    {
        $this->configure('->phpunitCompatibility()');
        $this->write('tests/FooTest.php', "<?php\n\nuse PHPUnit\\Framework\\Attributes\\{Test, Group};\n");

        [$exit, $output] = $this->doctor([]);

        self::assertSame(1, $exit, $output);
        self::assertStringContainsString('tests/FooTest.php:3 names PHPUnit\Framework\Attributes, which ->phpunitCompatibility() answers for vendor code only — import Crucible\'s classes instead.', $output);
    }

    /** A helper outside the suites but in autoload-dev is the project's own code too. */
    public function testAnAutoloadDevHelperIsScanned(): void
    {
        $this->configure('->phpunitCompatibility()');
        file_put_contents($this->dir . '/composer.json', '{"autoload-dev":{"psr-4":{"Tests\\\\":"support/"}}}');
        $this->write('support/Helper.php', "<?php\n\nnamespace Tests;\n\nfunction check(): void { \\PHPUnit\\Framework\\Assert::assertTrue(true); }\n");

        [$exit, $output] = $this->doctor([]);

        self::assertSame(1, $exit, $output);
        self::assertStringContainsString('support/Helper.php:5 names PHPUnit\Framework\Assert', $output);
    }

    public function testUndeclaredNamesAreNotTheDoctorsToFlag(): void
    {
        $this->configure('');
        $this->write('tests/FooTest.php', "<?php\n\nuse PHPUnit\\Framework\\TestCase;\n");

        [$exit, $output] = $this->doctor([]);

        self::assertSame(0, $exit, $output);
        self::assertStringNotContainsString('names PHPUnit', $output);
    }

    /** A name in a comment or a string is not a use. */
    public function testCrucibleNamesPassWithTheDeclaration(): void
    {
        $this->configure('->phpunitCompatibility()');
        $this->write('tests/FooTest.php', "<?php\n\nuse LucianoPereira\\Crucible\\Framework\\TestCase;\n\n// was PHPUnit\\Framework\\TestCase\nfinal class FooTest extends TestCase { private string \$was = 'PHPUnit\\Framework\\TestCase'; }\n");

        [$exit, $output] = $this->doctor([]);

        self::assertSame(0, $exit, $output);
        self::assertStringContainsString('The project\'s own files use Crucible\'s names', $output);
    }

    public function testADeclaredMockeryNameIsAProblemOnlyWithoutTheRealPackage(): void
    {
        $this->configure('->mockeryCompatibility()');
        $this->write('tests/FooTest.php', "<?php\n\nuse Mockery;\n");

        [$exit, $output] = $this->doctor([]);

        self::assertSame(1, $exit, $output);
        self::assertStringContainsString('tests/FooTest.php:3 names Mockery, which ->mockeryCompatibility() answers for vendor code only', $output);

        Runtime::setTerminal(new FakeTerminal(interactive: false));

        [$exit, $output] = $this->doctor(['mockery/mockery']);

        // An installed Mockery loads its own names, so the run refuses the
        // declaration beside it (D-202): that is the problem, not the use.
        self::assertSame(1, $exit, $output);
        self::assertStringContainsString('->mockeryCompatibility() is declared, and mockery/mockery is installed, which loads its own names: the run refuses the declaration', $output);
        self::assertStringNotContainsString('tests/FooTest.php:3 names Mockery', $output);
    }

    /** Found dogfooding the doctor on this repository: it is the package, so it has no vendor/bin/crucible. */
    public function testCruciblesOwnCheckoutRunsThroughItsOwnBinary(): void
    {
        unlink($this->dir . '/vendor/bin/crucible');
        $this->write('crucible', "#!/usr/bin/env php\n");

        [, $output] = $this->doctor([]);
        self::assertStringContainsString('vendor/bin/crucible is missing', $output, 'a project that installs Crucible still needs vendor/bin/crucible');

        Runtime::setTerminal(new FakeTerminal(interactive: false));
        $this->write('composer.json', '{"name":"cruciblephp/crucible"}');

        [, $output] = $this->doctor([]);
        self::assertStringContainsString('This is Crucible\'s own checkout; its binary is ./crucible.', $output);
        self::assertStringNotContainsString('vendor/bin/crucible is missing', $output);
    }

    public function testAConfigurationThatCannotLoadIsANoteNotAProblem(): void
    {
        [$exit, $output] = $this->doctor([]);

        self::assertSame(0, $exit, $output);
        self::assertStringContainsString('crucible.php could not be loaded, so its declared names were not checked', $output);
    }

    private function configure(string $declaration): void
    {
        file_put_contents($this->dir . '/crucible.php', <<<PHP
            <?php

            return \\LucianoPereira\\Crucible\\Configuration\\Crucible::configure()
                ->testSuite('unit', 'tests')
                {$declaration};
            PHP);
    }

    private function write(string $relative, string $contents): void
    {
        $path = $this->dir . '/' . $relative;

        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0o777, true);
        }

        file_put_contents($path, $contents);
    }

    /**
     * @param list<string> $packages
     *
     * @return array{int, string}
     */
    private function doctor(array $packages): array
    {
        $installed = static fn(string $package): bool => in_array($package, $packages, true);

        $exit = (new DoctorCommand($installed))->execute(new WorkingDirectory($this->dir));

        $terminal = Runtime::terminal();
        $output   = $terminal instanceof FakeTerminal ? $terminal->output() : '';

        return [$exit, $output];
    }

    private function remove(string $path): void
    {
        if (!is_dir($path)) {
            if (file_exists($path)) {
                unlink($path);
            }

            return;
        }

        foreach ((array) scandir($path) as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                $this->remove($path . '/' . $entry);
            }
        }

        rmdir($path);
    }
}
