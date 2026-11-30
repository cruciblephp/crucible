<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\CLI\Commands;

use Closure;
use Composer\InstalledVersions;
use FilesystemIterator;
use LucianoPereira\Crucible\CLI\Phpstan;
use LucianoPereira\Crucible\CLI\PhpstanNeon;
use LucianoPereira\Crucible\Compat\ForeignNameUse;
use LucianoPereira\Crucible\Compat\MockeryCompatibility;
use LucianoPereira\Crucible\Compat\PhpUnitCompatibility;
use LucianoPereira\Crucible\Configuration\Configuration;
use LucianoPereira\Crucible\Configuration\Loader;
use LucianoPereira\Crucible\Console\Output\CliOutput;
use LucianoPereira\Crucible\Exceptions\ConfigurationException;
use LucianoPereira\Crucible\Filesystem\WorkingDirectory;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

use function array_keys;
use function file_get_contents;
use function in_array;
use function is_array;
use function is_dir;
use function is_file;
use function is_string;
use function json_decode;
use function sort;
use function sprintf;
use function str_ends_with;
use function str_starts_with;

/**
 * `crucible doctor`: the migration's current state, in one answer.
 *
 * The engine is not the hard part of leaving PHPUnit; the edges are:
 * a PHPStan extension that still pulls PHPUnit in, a Testbench meta
 * package that requires it, a phpunit.xml nobody migrated, a Laravel
 * package discovery switch that turns the bridge off. Each check names
 * the command or package that fixes it.
 *
 * Exit 1 only for a problem that stops the drop-in story; PHPUnit still
 * installed (migration mode) and a phpunit.xml still present are notes,
 * not failures.
 */
final readonly class DoctorCommand
{
    /**
     * @param ?Closure(string): bool $installed package presence, for tests
     */
    public function __construct(private ?Closure $installed = null) {}

    public function execute(WorkingDirectory $workingDirectory): int
    {
        $installed = $this->installed ?? static fn(string $package): bool => InstalledVersions::isInstalled($package);
        $problems  = 0;
        $warnings  = 0;

        $line = static function (string $level, string $message) use (&$problems, &$warnings): void {
            CliOutput::line(sprintf('  %-7s %s', $level, $message));

            if ($level === 'problem') {
                $problems++;
            }

            if ($level === 'warn') {
                $warnings++;
            }
        };

        CliOutput::line('Crucible doctor');
        CliOutput::line();

        if (is_file($workingDirectory->path . '/vendor/bin/crucible')) {
            $line('ok', 'vendor/bin/crucible is installed.');
        } else {
            $line('problem', 'vendor/bin/crucible is missing — run composer install in this project.');
        }

        if (is_file($workingDirectory->path . '/crucible.php')) {
            $line('ok', 'crucible.php is present.');
        } else {
            $line('note', 'No crucible.php — run crucible --init or crucible migrate-config.');
        }

        foreach (['phpunit.xml', 'phpunit.xml.dist'] as $file) {
            if (is_file($workingDirectory->path . '/' . $file)) {
                $line('note', $file . ' is still here — run crucible migrate-config, then remove it.');
            }
        }

        // Laravel and testbench require the real PHPUnit; telling those
        // projects to remove it breaks the framework. Migration mode is
        // the supported route, and the aliases already run Laravel's
        // own TestCase (D-139).
        $framework = $installed('laravel/framework')
            || $installed('orchestra/testbench')
            || $installed('orchestra/testbench-core');

        if ($installed('phpunit/phpunit')) {
            $line('note', $framework
                ? 'phpunit/phpunit is installed because Laravel/testbench requires it: keep it and use ->phpunitCompatibility() in migration mode.'
                : 'phpunit/phpunit is installed: with ->phpunitCompatibility() Crucible is in migration mode; without it, tests extend Crucible\'s TestCase.');
        }

        $this->foreignNames($workingDirectory, $installed, $line);

        if ($installed('orchestra/testbench')) {
            $line('warn', 'orchestra/testbench (the meta package) requires phpunit/phpunit; switch to orchestra/testbench-core and keep ->phpunitCompatibility().');
        } elseif ($installed('orchestra/testbench-core')) {
            $line('ok', 'orchestra/testbench-core is installed without the PHPUnit meta package.');
        }

        foreach (['phpstan/phpstan-phpunit', 'pestphp/pest-plugin-phpstan'] as $duplicate) {
            if (!$installed($duplicate)) {
                continue;
            }

            // With real PHPUnit installed, phpstan-phpunit is the
            // analyser companion for the real assertion classes, not a
            // duplicate of Crucible's extension.
            if ($duplicate === 'phpstan/phpstan-phpunit' && $installed('phpunit/phpunit')) {
                $line('note', 'phpstan/phpstan-phpunit is installed: in migration mode it is the companion for the real PHPUnit assertions; keep it.');

                continue;
            }

            $line('problem', $duplicate . ' duplicates Crucible\'s PHPStan extension — composer remove --dev ' . $duplicate);
        }

        $extension = Phpstan::extension($workingDirectory);
        $config    = Phpstan::projectConfiguration($workingDirectory);
        $installer = $installed('phpstan/extension-installer') || PhpstanNeon::installerLoadsExtension($workingDirectory);

        if ($extension === null) {
            $line('note', 'Crucible\'s PHPStan extension is not installed here.');
        } elseif (!$installer) {
            $existing = $config === null ? false : file_get_contents($workingDirectory->path . '/' . $config);

            if (!is_string($existing) || !PhpstanNeon::alreadyWired($existing, $extension)) {
                $line('note', 'Crucible\'s PHPStan extension is not wired — run crucible phpstan-init.');
            } else {
                $line('ok', 'Crucible\'s PHPStan extension is wired in ' . $config . '.');
            }
        } else {
            $existing = $config === null ? false : file_get_contents($workingDirectory->path . '/' . $config);

            if (is_string($existing) && PhpstanNeon::alreadyWired($existing, $extension)) {
                $line('problem', 'phpstan/extension-installer loads Crucible\'s extension, and ' . $config . ' includes it too — PHPStan refuses a file included twice.');
            } else {
                $line('ok', 'phpstan/extension-installer loads Crucible\'s PHPStan extension.');
            }
        }

        if ($installed('laravel/framework')) {
            $manifest = is_file($workingDirectory->path . '/composer.json')
                ? json_decode((string) file_get_contents($workingDirectory->path . '/composer.json'), true)
                : null;
            $extra        = is_array($manifest) && is_array($manifest['extra'] ?? null) ? $manifest['extra'] : [];
            $laravel      = is_array($extra['laravel'] ?? null) ? $extra['laravel'] : [];
            $dontDiscover = is_array($laravel['dont-discover'] ?? null) ? $laravel['dont-discover'] : [];

            if (in_array('cruciblephp/crucible', $dontDiscover, true)) {
                $line('problem', 'composer.json disables package discovery for cruciblephp/crucible — the artisan test bridge cannot register.');
            } else {
                $line('ok', 'Laravel detected; package discovery can register the artisan test bridge.');
            }
        }

        CliOutput::line();
        CliOutput::line(sprintf(
            '%d problem%s, %d warning%s.',
            $problems,
            $problems === 1 ? '' : 's',
            $warnings,
            $warnings === 1 ? '' : 's',
        ));

        return $problems === 0 ? 0 : 1;
    }

    /**
     * A declared foreign name is for code the project cannot edit (D-200);
     * each use of one in the project's own files is a problem, named with
     * its file, line and the Crucible class to import instead.
     *
     * @param Closure(string): bool          $installed
     * @param Closure(string, string): void $line
     */
    private function foreignNames(WorkingDirectory $workingDirectory, Closure $installed, Closure $line): void
    {
        $loader = new Loader();

        if (!$loader->exists($workingDirectory)) {
            return;
        }

        try {
            $configuration = $loader->load($workingDirectory)->configuration;
        } catch (ConfigurationException $e) {
            $line('note', 'crucible.php could not be loaded, so its declared names were not checked: ' . $e->getMessage());

            return;
        }

        $declarations = [];

        if ($configuration->phpunitCompatibility) {
            $declarations['->phpunitCompatibility()'] = PhpUnitCompatibility::aliases();
        }

        // An installed Mockery is never masked: its names are the real package's.
        if ($configuration->mockeryCompatibility && !$installed('mockery/mockery')) {
            $declarations['->mockeryCompatibility()'] = MockeryCompatibility::aliases();
        }

        if ($declarations === []) {
            return;
        }

        $found = 0;

        foreach ($this->projectFiles($configuration, $workingDirectory) as $file) {
            foreach ($declarations as $declaration => $names) {
                foreach (ForeignNameUse::in($file, $names) as $use) {
                    $found++;
                    $line('problem', sprintf(
                        '%s:%d names %s, which %s answers for vendor code only — %s.',
                        $workingDirectory->relative($use->file),
                        $use->line,
                        $use->name,
                        $declaration,
                        $use->target === null ? 'import Crucible\'s classes instead' : 'import ' . $use->target,
                    ));
                }
            }
        }

        if ($found === 0) {
            $line('ok', 'The project\'s own files use Crucible\'s names; the declared ones serve vendor code only.');
        }
    }

    /**
     * The project's own PHP files: the configured suites, the source scope and
     * composer.json's autoload-dev PSR-4 directories — never vendor/.
     *
     * @return list<non-empty-string>
     */
    private function projectFiles(Configuration $configuration, WorkingDirectory $workingDirectory): array
    {
        $directories = [];
        $files       = [];

        foreach ($configuration->testSuites as $suite) {
            $directories = [...$directories, ...$suite->directories];
            $files       = [...$files, ...$suite->files];
        }

        $directories = [...$directories, ...$configuration->source->includeDirectories, ...$this->autoloadDevDirectories($workingDirectory)];
        $files       = [...$files, ...$configuration->source->includeFiles];
        $vendor      = $workingDirectory->path . '/vendor/';
        $found       = [];

        foreach ($files as $file) {
            $absolute = $workingDirectory->absolute($file);

            if (is_file($absolute)) {
                $found[$absolute] = true;
            }
        }

        foreach ($directories as $directory) {
            $absolute = $workingDirectory->absolute($directory);

            if (!is_dir($absolute)) {
                continue;
            }

            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($absolute, FilesystemIterator::SKIP_DOTS));

            foreach ($iterator as $entry) {
                if (!$entry instanceof SplFileInfo || !$entry->isFile() || !str_ends_with($entry->getFilename(), '.php')) {
                    continue;
                }

                $path = $entry->getPathname();

                if ($path !== '' && !str_starts_with($path, $vendor)) {
                    $found[$path] = true;
                }
            }
        }

        $paths = array_keys($found);
        sort($paths);

        return $paths;
    }

    /**
     * @return list<string>
     */
    private function autoloadDevDirectories(WorkingDirectory $workingDirectory): array
    {
        $manifest = is_file($workingDirectory->path . '/composer.json')
            ? json_decode((string) file_get_contents($workingDirectory->path . '/composer.json'), true)
            : null;
        $autoload    = is_array($manifest) && is_array($manifest['autoload-dev'] ?? null) ? $manifest['autoload-dev'] : [];
        $psr4        = is_array($autoload['psr-4'] ?? null) ? $autoload['psr-4'] : [];
        $directories = [];

        foreach ($psr4 as $paths) {
            foreach ((array) $paths as $path) {
                if (is_string($path) && $path !== '') {
                    $directories[] = $path;
                }
            }
        }

        return $directories;
    }
}
