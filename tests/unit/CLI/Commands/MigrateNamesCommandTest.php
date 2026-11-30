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
use LucianoPereira\Crucible\CLI\CliOptions;
use LucianoPereira\Crucible\CLI\Commands\DoctorCommand;
use LucianoPereira\Crucible\CLI\Commands\MigrateNamesCommand;
use LucianoPereira\Crucible\Compat\ForeignNameUse;
use LucianoPereira\Crucible\Compat\Migration\NameRewriter;
use LucianoPereira\Crucible\Console\Runtime\Runtime;
use LucianoPereira\Crucible\Console\Terminal\FakeTerminal;
use LucianoPereira\Crucible\Filesystem\WorkingDirectory;
use LucianoPereira\Crucible\Framework\TestCase;

use function dirname;
use function exec;
use function file_exists;
use function file_get_contents;
use function file_put_contents;
use function implode;
use function is_dir;
use function mkdir;
use function rmdir;
use function scandir;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;

use const PHP_BINARY;

/**
 * D-200: `crucible migrate-names` rewrites what `crucible doctor` reports, the
 * declared foreign names in the project's own files, to the Crucible classes
 * the declaration answers them with.
 */
#[CoversClass(MigrateNamesCommand::class)]
#[CoversClass(NameRewriter::class)]
#[CoversClass(ForeignNameUse::class)]
final class MigrateNamesCommandTest extends TestCase
{
    private const string BEFORE = <<<'SOURCE'
        <?php

        declare(strict_types=1);

        namespace Tests\Unit;

        use PHPUnit\Framework\TestCase;
        use PHPUnit\Framework\ExpectationFailedException;
        use PHPUnit\Framework\Attributes\{Test, Group};

        final class ExampleTest extends TestCase
        {
            #[Test]
            #[Group('names')]
            public function itRuns(): void
            {
                \PHPUnit\Framework\Assert::assertTrue(true);
                // PHPUnit\Framework\TestCase in a comment is not a name
                $kept = 'PHPUnit\Framework\TestCase';
                self::assertInstanceOf(ExpectationFailedException::class, new ExpectationFailedException('x'));
            }
        }
        SOURCE;

    private const string AFTER = <<<'SOURCE'
        <?php

        declare(strict_types=1);

        namespace Tests\Unit;

        use LucianoPereira\Crucible\Framework\TestCase;
        use LucianoPereira\Crucible\Assert\AssertionFailedError as ExpectationFailedException;
        use LucianoPereira\Crucible\Attributes\{Test, Group};

        final class ExampleTest extends TestCase
        {
            #[Test]
            #[Group('names')]
            public function itRuns(): void
            {
                \LucianoPereira\Crucible\Assert\Assert::assertTrue(true);
                // PHPUnit\Framework\TestCase in a comment is not a name
                $kept = 'PHPUnit\Framework\TestCase';
                self::assertInstanceOf(ExpectationFailedException::class, new ExpectationFailedException('x'));
            }
        }
        SOURCE;

    /** @var non-empty-string */
    private string $dir;

    protected function setUp(): void
    {
        Runtime::setTerminal(new FakeTerminal(interactive: false));

        $this->dir = sys_get_temp_dir() . '/crucible-migrate-names-' . uniqid();

        mkdir($this->dir . '/tests/Unit', 0o777, true);
    }

    protected function tearDown(): void
    {
        $this->remove($this->dir);
    }

    public function testAloneItListsEveryRewriteAndWritesNothing(): void
    {
        $this->configure('->phpunitCompatibility()');
        $this->write('tests/Unit/ExampleTest.php', self::BEFORE);

        [$exit, $output] = $this->migrate();

        self::assertSame(1, $exit, 'Something is left to rewrite: ' . $output);
        self::assertStringContainsString('tests/Unit/ExampleTest.php:7  PHPUnit\Framework\TestCase → LucianoPereira\Crucible\Framework\TestCase', $output);
        self::assertStringContainsString('tests/Unit/ExampleTest.php:8  PHPUnit\Framework\ExpectationFailedException → LucianoPereira\Crucible\Assert\AssertionFailedError as ExpectationFailedException', $output);
        self::assertStringContainsString('tests/Unit/ExampleTest.php:9  PHPUnit\Framework\Attributes → LucianoPereira\Crucible\Attributes', $output);
        self::assertStringContainsString('tests/Unit/ExampleTest.php:17  \PHPUnit\Framework\Assert → \LucianoPereira\Crucible\Assert\Assert', $output);
        self::assertStringContainsString('4 names in 1 file to rewrite; run crucible migrate-names --auto-fix to write them.', $output);
        self::assertSame(self::BEFORE, file_get_contents($this->dir . '/tests/Unit/ExampleTest.php'));
    }

    /** The rewrite parses, the doctor finds nothing left, and --revert restores the file byte for byte. */
    public function testAutoFixWritesThemAndRevertRestoresThem(): void
    {
        $this->configure('->phpunitCompatibility()');
        $this->write('tests/Unit/ExampleTest.php', self::BEFORE);

        [$exit, $output] = $this->migrate(['--auto-fix']);

        self::assertSame(0, $exit, $output);
        self::assertSame(self::AFTER, file_get_contents($this->dir . '/tests/Unit/ExampleTest.php'));
        self::assertStringContainsString('rewritten; crucible migrate-names --revert restores them', $output);

        exec(PHP_BINARY . ' -l ' . $this->dir . '/tests/Unit/ExampleTest.php 2>&1', $lint, $lintExit);
        self::assertSame(0, $lintExit, implode("\n", $lint));

        Runtime::setTerminal(new FakeTerminal(interactive: false));
        (new DoctorCommand(static fn(string $package): bool => false))->execute(new WorkingDirectory($this->dir));
        self::assertStringContainsString('ok      The project\'s own files use Crucible\'s names', $this->output(), 'The doctor finds nothing left.');

        Runtime::setTerminal(new FakeTerminal(interactive: false));
        [$exit, $output] = $this->migrate(['--revert']);

        self::assertSame(0, $exit, $output);
        self::assertStringContainsString('1 file restored.', $output);
        self::assertSame(self::BEFORE, file_get_contents($this->dir . '/tests/Unit/ExampleTest.php'));
    }

    public function testAnImportThatSaysAsKeepsItsAlias(): void
    {
        $this->configure('->phpunitCompatibility()');
        $this->write('tests/Unit/BaseTest.php', "<?php\n\nuse PHPUnit\\Framework\\TestCase as Base;\n\nabstract class BaseTest extends Base {}\n");

        [$exit] = $this->migrate(['--auto-fix']);

        self::assertSame(0, $exit);
        self::assertSame(
            "<?php\n\nuse LucianoPereira\\Crucible\\Framework\\TestCase as Base;\n\nabstract class BaseTest extends Base {}\n",
            file_get_contents($this->dir . '/tests/Unit/BaseTest.php'),
        );
    }

    /** In a class body `use` is a trait, resolved against the namespace: it is written fully qualified. */
    public function testATraitUsedInAClassBodyIsWrittenFullyQualified(): void
    {
        $this->configure('->mockeryCompatibility()');
        $this->write('tests/Unit/MockTest.php', "<?php\n\nnamespace Tests\\Unit;\n\nfinal class MockTest\n{\n    use \\Mockery\\Adapter\\Phpunit\\MockeryPHPUnitIntegration;\n}\n");

        [$exit, $output] = $this->migrate(['--auto-fix']);

        self::assertSame(0, $exit, $output);
        self::assertSame(
            "<?php\n\nnamespace Tests\\Unit;\n\nfinal class MockTest\n{\n    use \\LucianoPereira\\Crucible\\Double\\Mockery\\MockeryPHPUnitIntegration;\n}\n",
            file_get_contents($this->dir . '/tests/Unit/MockTest.php'),
        );
    }

    /** A group whose names live in more than one Crucible namespace cannot become one group: it is reported. */
    public function testAGroupWithoutOneCrucibleNamespaceIsLeftForAHandEdit(): void
    {
        $this->configure('->phpunitCompatibility()');
        $source = "<?php\n\nuse PHPUnit\\Framework\\{TestCase, Assert};\n";
        $this->write('tests/Unit/GroupTest.php', $source);

        [$exit, $output] = $this->migrate(['--auto-fix']);

        self::assertSame(1, $exit, $output);
        self::assertStringContainsString('tests/Unit/GroupTest.php:3  PHPUnit\Framework — not rewritten', $output);
        self::assertStringContainsString('1 left for a hand edit.', $output);
        self::assertSame($source, file_get_contents($this->dir . '/tests/Unit/GroupTest.php'));
    }

    public function testNothingDeclaredIsNothingToRewrite(): void
    {
        $this->configure('');
        $this->write('tests/Unit/ExampleTest.php', self::BEFORE);

        [$exit, $output] = $this->migrate(['--auto-fix']);

        self::assertSame(0, $exit, $output);
        self::assertStringContainsString('crucible.php declares no foreign names', $output);
        self::assertSame(self::BEFORE, file_get_contents($this->dir . '/tests/Unit/ExampleTest.php'));
    }

    /**
     * @param list<string> $flags
     *
     * @return array{int, string}
     */
    private function migrate(array $flags = []): array
    {
        $options = CliOptions::fromArgv(['crucible', 'migrate-names', ...$flags]);

        self::assertInstanceOf(CliOptions::class, $options);

        $exit = (new MigrateNamesCommand(static fn(string $package): bool => false))->execute($options, new WorkingDirectory($this->dir));

        return [$exit, $this->output()];
    }

    private function output(): string
    {
        $terminal = Runtime::terminal();

        return $terminal instanceof FakeTerminal ? $terminal->output() : '';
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
