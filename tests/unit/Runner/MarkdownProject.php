<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Tests\Runner;

use Closure;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

use function bin2hex;
use function dirname;
use function explode;
use function fclose;
use function file_get_contents;
use function file_put_contents;
use function is_array;
use function is_dir;
use function is_resource;
use function is_string;
use function json_decode;
use function mkdir;
use function proc_close;
use function proc_open;
use function random_bytes;
use function rmdir;
use function stream_get_contents;
use function sys_get_temp_dir;
use function unlink;

/**
 * A throwaway project and a Crucible run in it, shared by the Markdown tests: one place to
 * create the files, one place to read the event stream, one place to remove the tree.
 */
trait MarkdownProject
{
    /**
     * @param array<string, string> $files project-relative path => contents
     */
    protected function project(array $files): string
    {
        $root = sys_get_temp_dir() . '/crucible-markdown-' . bin2hex(random_bytes(6));

        foreach ($files as $name => $contents) {
            $path = $root . '/' . $name;

            if (!is_dir(dirname($path))) {
                mkdir(dirname($path), 0o777, true);
            }

            file_put_contents($path, $contents);
        }

        file_put_contents($root . '/crucible.php', $this->configuration());

        return $root;
    }

    /**
     * A project that exists for the callback and is removed even when the callback throws.
     *
     * @param array<string, string> $files project-relative path => contents
     * @param Closure(string): void $test  the body, given the project root
     */
    protected function withProject(array $files, Closure $test): void
    {
        $root = $this->project($files);

        try {
            $test($root);
        } finally {
            $this->remove($root);
        }
    }

    /**
     * @param list<string> $arguments
     *
     * @return array{int, array<string, string>} exit, every test's outcome by id
     */
    protected function run(string $root, array $arguments = []): array
    {
        $events  = $root . '/events.ndjson';
        $process = proc_open(
            [PHP_BINARY, dirname(__DIR__, 3) . '/crucible', '--configuration', $root . '/crucible.php', '--log-events-json', $events, ...$arguments],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $root,
        );

        if (!is_resource($process)) {
            return [-1, []];
        }

        stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $this->outcomes($events)];
    }

    /** @return array<string, string> */
    protected function outcomes(string $events): array
    {
        $outcomes = [];

        foreach (explode("\n", (string) @file_get_contents($events)) as $line) {
            $event = $line === '' ? null : json_decode($line, true);

            if (!is_array($event) || ($event['event'] ?? '') !== 'test:finish') {
                continue;
            }

            $id      = $event['id'] ?? null;
            $outcome = $event['outcome'] ?? null;

            if (is_string($id) && is_string($outcome)) {
                $outcomes[$id] = $outcome;
            }
        }

        return $outcomes;
    }

    protected function remove(string $root): void
    {
        if (!is_dir($root)) {
            return;
        }

        $entries = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($entries as $entry) {
            if (!$entry instanceof SplFileInfo) {
                continue;
            }

            $entry->isDir() ? @rmdir($entry->getPathname()) : @unlink($entry->getPathname());
        }

        @rmdir($root);
    }

    protected function configuration(): string
    {
        return <<<'PHP'
            <?php

            declare(strict_types=1);

            use LucianoPereira\Crucible\Configuration\Crucible;

            return Crucible::configure()
                ->colors(false)
                ->testSuite('Unit', ['tests']);
            PHP;
    }
}
