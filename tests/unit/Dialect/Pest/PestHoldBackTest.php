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
use LucianoPereira\Crucible\Dialect\Pest\PestHoldBack;
use LucianoPereira\Crucible\Framework\TestCase;

use function array_map;
use function dirname;
use function escapeshellarg;
use function exec;
use function file_put_contents;
use function implode;
use function is_dir;
use function json_encode;
use function mkdir;
use function rmdir;
use function scandir;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;
use function var_export;

use const PHP_BINARY;

/**
 * Pest's family held back before the autoloader, and its plugins released
 * once Crucible's vocabulary exists (D-203). The child process runs against a
 * vendor laid out the way Composer lays out a Pest project: a plugin whose
 * `files` entry calls expect()->extend() while it loads, and a package outside
 * the family whose `files` entry must load as usual.
 */
#[CoversClass(PestHoldBack::class)]
#[CoversClass(PestBuilder::class)]
final class PestHoldBackTest extends TestCase
{
    private string $root = '';

    protected function tearDown(): void
    {
        if ($this->root !== '') {
            $this->remove($this->root);
        }
    }

    public function testTheFamilyIsPestItsPluginApiAndEveryPackageThatRequiresThemAtAnyDepth(): void
    {
        $family = PestHoldBack::family([
            ['name' => 'pestphp/pest', 'require' => ['pestphp/pest-plugin' => '^5']],
            ['name' => 'pestphp/pest-plugin', 'require' => []],
            // A dependency of Pest, not a dependent, that loads before Pest's own files.
            ['name' => 'pestphp/pest-plugin-arch', 'require' => ['pestphp/pest-plugin' => '^5']],
            ['name' => 'pestphp/pest-plugin-laravel', 'require' => ['pestphp/pest' => '^5', 'laravel/framework' => '^13']],
            ['name' => 'acme/plugin-of-a-plugin', 'require' => ['pestphp/pest-plugin-laravel' => '^5']],
            ['name' => 'laravel/framework', 'require' => ['symfony/console' => '^8']],
        ]);

        self::assertSame(
            ['pestphp/pest', 'pestphp/pest-plugin', 'pestphp/pest-plugin-arch', 'pestphp/pest-plugin-laravel', 'acme/plugin-of-a-plugin'],
            $family,
        );
    }

    public function testThePluginsLoadAfterCruciblesVocabularyAndPestsOwnFunctionsNever(): void
    {
        $output = $this->run(<<<'PHP'
            echo json_encode([
                'pest' => function_exists('pest_probe_loaded'),
                'other' => function_exists('other_helper'),
                'expect' => function_exists('expect'),
            ]), "\n";
            \LucianoPereira\Crucible\Dialect\Pest\PestBuilder::ensureUsable();
            expect('x')->toBeProbe();
            echo "extension-works\n";
            echo json_encode(['pest' => function_exists('pest_probe_loaded')]), "\n";
            PHP);

        self::assertSame([
            json_encode(['pest' => false, 'other' => true, 'expect' => false]),
            'extension-works',
            json_encode(['pest' => false]),
        ], $output);
    }

    /**
     * @return list<string>
     */
    private function run(string $body): array
    {
        $this->root = sys_get_temp_dir() . '/crucible-hold-back-' . uniqid();
        $vendor     = $this->root . '/vendor';

        foreach (['/composer', '/pestphp/pest/src', '/pestphp/pest-plugin-laravel/src', '/other/lib'] as $directory) {
            mkdir($vendor . $directory, 0o777, true);
        }

        file_put_contents($vendor . '/pestphp/pest/src/Functions.php', '<?php function pest_probe_loaded(): void {}');
        file_put_contents(
            $vendor . '/pestphp/pest-plugin-laravel/src/Autoload.php',
            '<?php namespace Pest\Laravel; expect()->extend("toBeProbe", function () { return $this->toBe("x"); });',
        );
        file_put_contents($vendor . '/other/lib/helpers.php', '<?php function other_helper(): void {}');
        file_put_contents($vendor . '/composer/installed.json', (string) json_encode(['packages' => [
            ['name' => 'pestphp/pest', 'require' => [], 'install-path' => '../pestphp/pest'],
            ['name' => 'pestphp/pest-plugin-laravel', 'require' => ['pestphp/pest' => '*'], 'install-path' => '../pestphp/pest-plugin-laravel'],
            ['name' => 'other/lib', 'require' => [], 'install-path' => '../other/lib'],
        ]]));
        file_put_contents($vendor . '/composer/autoload_files.php', '<?php return ' . var_export([
            'other'  => $vendor . '/other/lib/helpers.php',
            'pest'   => $vendor . '/pestphp/pest/src/Functions.php',
            'plugin' => $vendor . '/pestphp/pest-plugin-laravel/src/Autoload.php',
        ], true) . ';');

        // As the crucible script does: mark before any autoloader, then the
        // project's `files` behind Composer's guard, then Crucible's classes.
        $crucible = dirname(__DIR__, 4);
        $script   = $this->root . '/run.php';
        file_put_contents($script, '<?php require ' . var_export($crucible . '/src/Dialect/Pest/PestHoldBack.php', true) . ';'
            . '\LucianoPereira\Crucible\Dialect\Pest\PestHoldBack::mark(' . var_export($vendor, true) . ');'
            . 'foreach (require ' . var_export($vendor . '/composer/autoload_files.php', true) . ' as $hash => $file) {'
            . ' if (empty($GLOBALS["__composer_autoload_files"][$hash])) { $GLOBALS["__composer_autoload_files"][$hash] = true; require $file; } }'
            . 'require ' . var_export($crucible . '/vendor/autoload.php', true) . ';'
            . "\n" . $body);

        exec(implode(' ', array_map(escapeshellarg(...), [PHP_BINARY, $script])) . ' 2>&1', $output);

        return $output;
    }

    private function remove(string $path): void
    {
        if (!is_dir($path)) {
            @unlink($path);

            return;
        }

        $entries = scandir($path);

        foreach ($entries === false ? [] : $entries as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                $this->remove($path . '/' . $entry);
            }
        }

        rmdir($path);
    }
}
