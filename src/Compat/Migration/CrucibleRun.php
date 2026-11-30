<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Compat\Migration;

use LucianoPereira\Crucible\Filesystem\WorkingDirectory;
use LucianoPereira\Crucible\Runner\Process\NullDevice;

use function file;
use function file_get_contents;
use function is_array;
use function is_file;
use function is_resource;
use function is_string;
use function json_decode;
use function proc_close;
use function proc_open;
use function unlink;

use const PHP_BINARY;

/**
 * Runs Crucible itself as a child process — the same subprocess
 * pattern `FlakesCommand::childOutcomes()` already uses for its own
 * rounds, reused here for `compat-check`'s Crucible-side outcomes.
 */
final readonly class CrucibleRun
{
    /**
     * The child command: the crucible binary, run as itself.
     *
     * compat-check compares two engines, so it needs both live, and on a
     * pest project Pest publishes test(), it() and expect() through
     * Composer's `files` autoload before any Crucible code runs. The child
     * once carried the vocabulary prelude by `-d auto_prepend_file` for that
     * (D-111). The crucible script now holds Pest's family back itself before
     * it requires the autoloader (D-203), so the child needs nothing more.
     *
     * @param list<non-empty-string> $extraArgs
     *
     * @return list<string>
     */
    public static function command(string $binary, array $extraArgs, string $eventsFile): array
    {
        return [
            PHP_BINARY,
            $binary,
            ...$extraArgs,
            '--log-events-json',
            $eventsFile,
        ];
    }

    /**
     * @param non-empty-string       $binary           path to the crucible binary
     * @param list<non-empty-string> $extraArgs
     * @param non-empty-string       $eventsFile
     *
     * @return array<string, string> "FQCN::method#dataset" => outcome
     */
    public static function outcomes(string $binary, array $extraArgs, WorkingDirectory $workingDirectory, string $eventsFile): array
    {
        return self::run($binary, $extraArgs, $workingDirectory, $eventsFile)['outcomes'];
    }

    /**
     * The outcomes, each failing test's message, and what the run printed.
     *
     * The printed output is kept because a run that built no tests says
     * why only there: an abstract class, an argument error in Pest.php.
     *
     * @param non-empty-string       $binary
     * @param list<non-empty-string> $extraArgs
     * @param non-empty-string       $eventsFile
     *
     * @return array{outcomes: array<string, string>, messages: array<string, string>, output: string}
     */
    public static function run(string $binary, array $extraArgs, WorkingDirectory $workingDirectory, string $eventsFile): array
    {
        $outputFile = $eventsFile . '.out';

        $process = proc_open(
            self::command($binary, $extraArgs, $eventsFile),
            [0 => ['file', NullDevice::path(), 'r'], 1 => ['file', $outputFile, 'w'], 2 => ['file', $outputFile, 'a']],
            $pipes,
            $workingDirectory->path,
        );

        if (is_resource($process)) {
            proc_close($process);
        }

        $outcomes = self::parseEvents($eventsFile);
        $messages = self::parseMessages($eventsFile);
        $output   = is_file($outputFile) ? (string) file_get_contents($outputFile) : '';

        foreach ([$eventsFile, $outputFile] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        return ['outcomes' => $outcomes, 'messages' => $messages, 'output' => $output];
    }

    /**
     * The pure parsing half, public so it can be unit-tested against a
     * fixture NDJSON file without a real Crucible subprocess.
     *
     * @param non-empty-string $eventsFile
     *
     * @return array<string, string>
     */
    public static function parseEvents(string $eventsFile): array
    {
        $outcomes = [];
        $lines    = is_file($eventsFile) ? file($eventsFile) : false;

        foreach ($lines === false ? [] : $lines as $line) {
            $event = json_decode($line, true);

            if (is_array($event)
                && ($event['event'] ?? null) === 'test:finish'
                && is_string($event['id'] ?? null)
                && is_string($event['outcome'] ?? null)
            ) {
                $outcomes[$event['id']] = $event['outcome'];
            }
        }

        return $outcomes;
    }

    /**
     * The failure or error message of each test that did not pass.
     *
     * @param non-empty-string $eventsFile
     *
     * @return array<string, string>
     */
    public static function parseMessages(string $eventsFile): array
    {
        $messages = [];
        $lines    = is_file($eventsFile) ? file($eventsFile) : false;

        foreach ($lines === false ? [] : $lines as $line) {
            $event = json_decode($line, true);

            if (is_array($event)
                && ($event['event'] ?? null) === 'test:finish'
                && is_string($event['id'] ?? null)
                && is_array($event['error'] ?? null)
                && is_string($event['error']['message'] ?? null)
            ) {
                $messages[$event['id']] = $event['error']['message'];
            }
        }

        return $messages;
    }
}
