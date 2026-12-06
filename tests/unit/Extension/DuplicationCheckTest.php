<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Tests\Extension;

use LucianoPereira\Crucible\Attributes\CoversClass;
use LucianoPereira\Crucible\Exceptions\ConfigurationException;
use LucianoPereira\Crucible\Extension\Artifact\Claim;
use LucianoPereira\Crucible\Extension\Duplication\DuplicationCheck;
use LucianoPereira\Crucible\Filesystem\WorkingDirectory;
use LucianoPereira\Crucible\Framework\TestCase;
use ReflectionClass;

use function class_exists;
use function dirname;
use function file_get_contents;
use function file_put_contents;
use function getmypid;
use function is_dir;
use function is_file;
use function mkdir;
use function sprintf;
use function strlen;
use function substr;
use function sys_get_temp_dir;
use function unlink;

/**
 * The duplication check against the real phpcpd-next (`phpcpd-main/`,
 * ORACLES.md), because a duplication detector stubbed out proves only
 * that the stub was called.
 */
#[CoversClass(DuplicationCheck::class)]
final class DuplicationCheckTest extends TestCase
{
    /** @var non-empty-string */
    private string $scratch = '/tmp';

    protected function setUp(): void
    {
        $autoload = dirname(__DIR__, 3) . '/phpcpd-main/vendor/autoload.php';

        if (!class_exists(\LucianoPereira\PhpcpdNext\Phpcpd::class) && is_file($autoload)) {
            require_once $autoload;
        }

        $this->scratch = sys_get_temp_dir() . '/crucible-duplication-' . getmypid();

        if (!is_dir($this->scratch)) {
            mkdir($this->scratch, 0o777, true);
        }
    }

    protected function tearDown(): void
    {
        foreach (['Alpha.php', 'Beta.php', 'Only.php', 'Beta.crucible.md'] as $file) {
            if (is_file($this->scratch . '/' . $file)) {
                unlink($this->scratch . '/' . $file);
            }
        }
    }

    public function testItNamesItselfWithoutNeedingTheTool(): void
    {
        self::assertSame('Duplication', (new DuplicationCheck())->label());
    }

    public function testAskingForTheCheckWithoutTheToolSaysWhichPackageIsMissing(): void
    {
        if (class_exists(\LucianoPereira\PhpcpdNext\Phpcpd::class)) {
            $this->markTestSkipped('phpcpd-next is installed, so its absence cannot be observed.');
        }

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('phpcpd-next/phpcpd');

        (new DuplicationCheck(paths: [$this->scratch]))->inspect(new WorkingDirectory($this->scratch));
    }

    public function testCleanSourcePresentsNothingToJudge(): void
    {
        $this->requireOracle();

        $this->write('Only.php', 'Only');

        $claim = $this->claim(new DuplicationCheck(paths: [$this->scratch], minTokens: 40));

        self::assertSame(0, $claim->actual);
        self::assertSame(0, $claim->expected);
        self::assertNull($claim->detail, 'a clean project has no detail to print');
    }

    /**
     * The adapter does not impose its own thresholds: null means the tool's default, and an
     * explicit value is what the tool is given. The panel's 70 is a caller's choice, not the
     * adapter's.
     */
    public function testTheAdaptersThresholdsAreTheToolsOwnWhenUnset(): void
    {
        $constructor = (new ReflectionClass(DuplicationCheck::class))->getConstructor();

        self::assertNotNull($constructor);

        $defaults = [];

        foreach ($constructor->getParameters() as $parameter) {
            $defaults[$parameter->getName()] = $parameter->getDefaultValue();
        }

        self::assertArrayHasKey('minLines', $defaults);
        self::assertArrayHasKey('minTokens', $defaults);
        self::assertNull($defaults['minLines'], 'minLines must inherit the tool default');
        self::assertNull($defaults['minTokens'], 'minTokens must inherit the tool default');
    }

    public function testTheAdapterPassesTheThresholdsToTheTool(): void
    {
        $this->requireOracle();

        $this->write('Alpha.php', 'Alpha');
        $this->write('Beta.php', 'Beta');

        foreach ([null, 70, 40] as $tokens) {
            $claim = $this->claim(new DuplicationCheck(paths: [$this->scratch], minTokens: $tokens));
            $tool  = \LucianoPereira\PhpcpdNext\Phpcpd::detect(paths: [$this->scratch], minTokens: $tokens);

            self::assertSame(
                $tool->count(),
                $claim->actual,
                'minTokens=' . ($tokens === null ? 'default' : (string) $tokens),
            );
        }
    }

    public function testDuplicationIsPresentedAsFactsRatherThanAVerdict(): void
    {
        $this->requireOracle();

        $detail = $this->detailOf($this->twoClones());

        self::assertStringContainsString('Alpha.php', $detail);
        self::assertStringContainsString('Beta.php', $detail);
        self::assertStringContainsString('lines duplicated across', $detail);
    }

    /**
     * D-208: a `.crucible.md` test file is code, so the check reads it as the PHP it compiles to. Seeing only `.php`, it
     * found 4 clones in the panel where 9 stood once its tests moved to Markdown: a green that measured less.
     */
    public function testACrucibleMarkdownFileIsScannedAndNamedByItsMarkdown(): void
    {
        $this->requireOracle();

        $this->write('Alpha.php', 'Alpha');
        $this->writeMarkdown('Beta.crucible.md', 'Beta');

        $detail = $this->detailOf(new DuplicationCheck(paths: [$this->scratch], minTokens: 40));

        self::assertStringContainsString('Alpha.php', $detail);
        self::assertStringContainsString('Beta.crucible.md:', $detail, 'the clone is named by its Markdown file and line');
        self::assertStringNotContainsString('.crucible.md.php', $detail, 'the compiled file leaked into the report');
    }

    public function testATolerantThresholdIsStillTheCallersToSet(): void
    {
        $this->requireOracle();

        $claim = $this->claim($this->twoClones(maxClones: 99));

        self::assertSame(99, $claim->expected, 'the plugin reports the threshold it was given');
        self::assertNull($claim->detail, 'within tolerance there is nothing to act on');
    }

    /** The two identical bodies the oracle always finds, and a check over them. */
    private function twoClones(?int $minTokens = 40, int $maxClones = 0): DuplicationCheck
    {
        $this->write('Alpha.php', 'Alpha');
        $this->write('Beta.php', 'Beta');

        return new DuplicationCheck(paths: [$this->scratch], maxClones: $maxClones, minTokens: $minTokens);
    }

    /** The artifact, narrowed: a check that presents anything else is a defect in itself. */
    private function claim(DuplicationCheck $check): Claim
    {
        $artifact = $check->inspect(new WorkingDirectory($this->scratch));

        if (!$artifact instanceof Claim) {
            self::fail('the duplication check must present a Claim');
        }

        return $artifact;
    }

    /** The detail of a check that found something, failing when it names nowhere. */
    private function detailOf(DuplicationCheck $check): string
    {
        $claim = $this->claim($check);

        self::assertGreaterThan(0, $claim->actual, 'a clone was expected');
        self::assertSame(0, $claim->expected);

        $detail = $claim->detail;

        if ($detail === null) {
            self::fail('duplication was found but nowhere named');
        }

        return $detail;
    }

    private function requireOracle(): void
    {
        if (!class_exists(\LucianoPereira\PhpcpdNext\Phpcpd::class)) {
            $this->markTestSkipped('No phpcpd-next install available — see ORACLES.md.');
        }
    }

    /** The same body as write()'s, as a Markdown test file: prose, then the code in a `php` block. */
    private function writeMarkdown(string $file, string $class): void
    {
        $this->write($file, $class);
        $php = (string) file_get_contents($this->scratch . '/' . $file);

        file_put_contents($this->scratch . '/' . $file, "# {$class}\n\nThe same body, in Markdown.\n\n```php\n" . substr($php, strlen("<?php\n")) . "```\n");
    }

    private function write(string $file, string $class): void
    {
        file_put_contents($this->scratch . '/' . $file, sprintf(<<<'PHP'
            <?php
            declare(strict_types=1);
            namespace CrucibleDuplicationFixture;
            final class %s
            {
                public function compute(array $rows, int $factor, string $label): array
                {
                    $out = [];
                    foreach ($rows as $key => $row) {
                        $value = (int) ($row['amount'] ?? 0);
                        $value = $value * $factor;
                        if ($value > 100) { $value = $value - 10; }
                        if ($value < 0) { $value = 0; }
                        $out[$key] = ['label' => $label, 'value' => $value, 'raw' => $row];
                    }
                    $total = 0;
                    foreach ($out as $entry) { $total += $entry['value']; }
                    $out['total'] = $total;
                    return $out;
                }
            }
            PHP, $class));
    }
}
