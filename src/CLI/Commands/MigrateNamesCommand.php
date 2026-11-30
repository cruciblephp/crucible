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
use LucianoPereira\Crucible\CLI\CliOptions;
use LucianoPereira\Crucible\Compat\DeclaredNames;
use LucianoPereira\Crucible\Compat\ForeignNameUse;
use LucianoPereira\Crucible\Compat\Migration\FixManifest;
use LucianoPereira\Crucible\Compat\Migration\NameRewriter;
use LucianoPereira\Crucible\Configuration\Loader;
use LucianoPereira\Crucible\Console\Output\CliOutput;
use LucianoPereira\Crucible\Exceptions\ConfigurationException;
use LucianoPereira\Crucible\Filesystem\WorkingDirectory;

use function count;
use function file_get_contents;
use function file_put_contents;
use function is_string;
use function sprintf;

/**
 * `crucible migrate-names` (D-200): the rewrite of what `crucible doctor`
 * reports. A declared foreign name in the project's own files becomes the
 * Crucible class its declaration answers it with; both commands read
 * DeclaredNames, so what one reports the other fixes.
 *
 * In the shape of `compat-check`: alone it lists every rewrite and writes
 * nothing; `--auto-fix` writes them, each file backed up in full first;
 * `--revert` restores every file the last `--auto-fix` touched.
 */
final readonly class MigrateNamesCommand
{
    /**
     * @param ?Closure(string): bool $installed package presence, for tests
     */
    public function __construct(private ?Closure $installed = null) {}

    public function execute(CliOptions $options, WorkingDirectory $workingDirectory): int
    {
        $manifest = new FixManifest(
            $workingDirectory->path . '/' . ($options->cacheDirectory ?? '.crucible.cache') . '/name-fixes.json',
        );

        if ($options->revert) {
            return $this->revert($manifest, $workingDirectory);
        }

        try {
            $configuration = (new Loader())->load($workingDirectory)->configuration;
        } catch (ConfigurationException $e) {
            CliOutput::line($e->getMessage());

            return 2;
        }

        $installed    = $this->installed ?? static fn(string $package): bool => InstalledVersions::isInstalled($package);
        $declarations = DeclaredNames::in($configuration, $installed);

        if ($declarations === []) {
            CliOutput::line('crucible.php declares no foreign names, so none are left to rewrite (D-200).');

            return 0;
        }

        $declared = [];

        foreach ($declarations as $names) {
            $declared = [...$declared, ...$names];
        }

        $names     = 0;
        $files     = 0;
        $unwritten = 0;

        foreach (DeclaredNames::projectFiles($configuration, $workingDirectory) as $file) {
            $source = file_get_contents($file);

            if (!is_string($source)) {
                continue;
            }

            $uses = ForeignNameUse::inSource($file, $source, $declared);

            if ($uses === []) {
                continue;
            }

            [$rewritten, $changes] = NameRewriter::rewrite($source, $uses, $declared);
            $relative              = $workingDirectory->relative($file);
            $files++;

            foreach ($changes as $change) {
                $names++;

                if ($change['to'] === null) {
                    $unwritten++;
                    CliOutput::line(sprintf('  %s:%d  %s — not rewritten: its names have no one Crucible namespace; import them one by one', $relative, $change['line'], $change['from']));

                    continue;
                }

                CliOutput::line(sprintf('  %s:%d  %s → %s', $relative, $change['line'], $change['from'], $change['to']));
            }

            if ($options->autoFix && $rewritten !== $source) {
                $manifest->backup($file, $source);
                file_put_contents($file, $rewritten);
            }
        }

        if ($names === 0) {
            CliOutput::line('The project\'s own files use Crucible\'s names; nothing to rewrite.');

            return 0;
        }

        CliOutput::line();
        CliOutput::line(sprintf(
            '%d name%s in %d file%s %s.',
            $names,
            $names === 1 ? '' : 's',
            $files,
            $files === 1 ? '' : 's',
            $options->autoFix
                ? 'rewritten; crucible migrate-names --revert restores them'
                : 'to rewrite; run crucible migrate-names --auto-fix to write them',
        ));

        if ($unwritten > 0) {
            CliOutput::line(sprintf('%d left for a hand edit.', $unwritten));
        }

        // Listing is the question "is anything left?", so a yes fails a CI
        // step; a write that left nothing for a hand edit is done.
        return $options->autoFix && $unwritten === 0 ? 0 : 1;
    }

    private function revert(FixManifest $manifest, WorkingDirectory $workingDirectory): int
    {
        if ($manifest->isEmpty()) {
            CliOutput::line('Nothing to revert.');

            return 0;
        }

        $restored = $manifest->revert();

        foreach ($restored as $file) {
            CliOutput::line('  restored ' . $workingDirectory->relative($file));
        }

        CliOutput::line(sprintf('%d file%s restored.', count($restored), count($restored) === 1 ? '' : 's'));

        return 0;
    }
}
