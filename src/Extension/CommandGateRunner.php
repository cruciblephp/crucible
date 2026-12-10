<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Extension;

use LucianoPereira\Crucible\Extension\Artifact\ExitStatus;
use LucianoPereira\Crucible\Filesystem\WorkingDirectory;

use function array_filter;
use function array_map;
use function array_values;
use function count;
use function explode;
use function hrtime;
use function is_resource;
use function preg_split;
use function proc_close;
use function proc_get_status;
use function proc_open;
use function proc_terminate;
use function stream_get_contents;
use function trim;
use function usleep;

use const PHP_OS_FAMILY;

/**
 * Runs a {@see CommandGate} and returns its {@see ExitStatus} — the
 * facts, not a verdict (Crucible tests those in {@see CheckRunner}).
 *
 * The child inherits the parent's standard streams, so its output
 * appears live on the console exactly as if it were run by hand — no
 * capture, no pipe to drain, no parse. argv is passed in list form, so
 * proc_open spawns without a shell: no quoting, no word-splitting, no
 * injection. A command that runs past its deadline is ended with all it
 * started, and reported as timed out — the run can never hang on a gate.
 */
final class CommandGateRunner
{
    private const int POLL_MICROSECONDS = 10_000;

    /** How long a timed-out command has to stop on SIGTERM before it is killed. */
    private const int GRACE_NANOSECONDS = 1_000_000_000;

    /**
     * The gate's own directory wins over the run's, when it pins one.
     */
    public function run(CommandGate $gate, WorkingDirectory $workingDirectory): ExitStatus
    {
        // Inherit stdin/stdout/stderr: the tool talks to the user
        // directly, Crucible reads only the exit status back.
        $descriptors = [STDIN, STDOUT, STDERR];
        $started     = hrtime(true);

        $process = proc_open(
            $gate->argv,
            $descriptors,
            $pipes,
            ($gate->workingDirectory ?? $workingDirectory)->path,
        );

        if (!is_resource($process)) {
            return new ExitStatus(ExitStatus::SPAWN_FAILED, $this->elapsed($started));
        }

        $deadline = $gate->timeout !== null ? $started + $gate->timeout * 1_000_000_000 : null;

        while (true) {
            $status = proc_get_status($process);

            if (!$status['running']) {
                proc_close($process);

                return new ExitStatus($status['exitcode'], $this->elapsed($started));
            }

            if ($deadline !== null && hrtime(true) >= $deadline) {
                $this->end($process, $status['pid']);

                return new ExitStatus(ExitStatus::SPAWN_FAILED, $this->elapsed($started), timedOut: true);
            }

            usleep(self::POLL_MICROSECONDS);
        }
    }

    /**
     * Ends a command that ran past its deadline, and everything it
     * started.
     *
     * Terminating the command alone leaves what it started running, a
     * shell's background job for one. And proc_close() waits for the
     * command to exit, so one that ignores SIGTERM would hold the run for
     * as long as it likes. So the process tree is read once, every
     * process in it is asked to stop, and what is still there after the
     * grace period is killed.
     *
     * The command keeps the terminal's process group, so its own group
     * cannot be signalled as one: a group of its own would leave the
     * foreground, stop at its first read of the terminal, and miss the
     * user's Ctrl-C.
     *
     * @param resource $process
     */
    private function end($process, int $pid): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            proc_terminate($process);
            proc_close($process);

            return;
        }

        $tree = [$pid, ...$this->descendants($pid)];

        $this->signal($tree, 'TERM');

        $grace = hrtime(true) + self::GRACE_NANOSECONDS;

        while (proc_get_status($process)['running'] && hrtime(true) < $grace) {
            usleep(self::POLL_MICROSECONDS);
        }

        $this->signal($tree, 'KILL');
        proc_close($process);
    }

    /**
     * Every process below $root, read from one `ps` listing. Empty when
     * there is no `ps` to ask.
     *
     * @return list<int>
     */
    private function descendants(int $root): array
    {
        $listing = proc_open(['ps', '-A', '-o', 'pid=', '-o', 'ppid='], [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);

        if (!is_resource($listing)) {
            return [];
        }

        $output = (string) stream_get_contents($pipes[1]);
        proc_close($listing);

        /** @var array<int, list<int>> $children */
        $children = [];

        foreach (explode("\n", $output) as $line) {
            $fields = preg_split('/\s+/', trim($line));

            if ($fields !== false && count($fields) === 2) {
                $children[(int) $fields[1]][] = (int) $fields[0];
            }
        }

        // Breadth first: each process found is searched in its turn.
        $found = [];

        for ($next = -1; $next < count($found); $next++) {
            foreach ($children[$next === -1 ? $root : $found[$next]] ?? [] as $child) {
                $found[] = $child;
            }
        }

        return $found;
    }

    /**
     * One `kill` for the whole tree: the utility is there wherever `ps`
     * is, where the posix extension is optional. A process that has
     * already gone is no error worth reading.
     *
     * @param list<int>     $pids
     * @param 'TERM'|'KILL' $signal
     */
    private function signal(array $pids, string $signal): void
    {
        // Never 0 or below: `kill -1` signals every process the user owns.
        $targets = array_map(static fn(int $pid): string => (string) $pid, array_values(array_filter($pids, static fn(int $pid): bool => $pid > 0)));

        if ($targets === []) {
            return;
        }

        $kill = proc_open(['kill', '-' . $signal, ...$targets], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);

        if (is_resource($kill)) {
            proc_close($kill);
        }
    }

    private function elapsed(int $started): float
    {
        return (hrtime(true) - $started) / 1_000_000_000;
    }
}
