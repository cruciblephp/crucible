<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

/*
 * A command line the run cannot proceed with exits 2, as PHPUnit's does:
 * an unknown option, an option missing its value, a bad --order-by, a
 * configuration file that is missing or does not load, and a bootstrap
 * that is not there. PHPUnit 13.4.7 exits 2 for each, and 1 for an
 * unknown --testsuite, which stays 1 here too.
 */

/**
 * Runs the binary in a fresh project with one suite and no tests, and
 * returns its exit code and stdout. A configuration given as text
 * replaces the project's own.
 *
 * @param list<string> $argv
 *
 * @return array{int, string}
 */
function refusedRun(array $argv, ?string $configuration = null): array
{
    $project = \sys_get_temp_dir() . '/crucible-refused-run-' . \uniqid();
    \mkdir($project . '/tests', 0o777, true);
    \file_put_contents($project . '/crucible.php', $configuration ?? <<<'PHP'
        <?php

        declare(strict_types=1);

        use LucianoPereira\Crucible\Configuration\Crucible;

        return Crucible::configure()->testSuite('unit', 'tests')->build();
        PHP);

    $process = \proc_open(
        [PHP_BINARY, \dirname(__DIR__, 3) . '/crucible', '--cache-directory', $project . '/cache', ...$argv],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        $project,
        [...\getenv(), 'NO_COLOR' => '1', 'TERM' => 'dumb'],
    );

    if (!\is_resource($process)) {
        throw new RuntimeException('crucible could not be started.');
    }

    $stdout = (string) \stream_get_contents($pipes[1]);
    \stream_get_contents($pipes[2]);
    $exit = \proc_close($process);

    \exec('rm -rf ' . \escapeshellarg($project));

    return [$exit, $stdout];
}

// The parser's refusals come before anything is loaded.
\it('exits 2 for an unknown option', function (): void {
    \expect(\refusedRun(['--no-such-option'])[0])->toBe(2);
});

\it('exits 2 for an option missing its value', function (): void {
    \expect(\refusedRun(['--filter'])[0])->toBe(2);
});

\it('exits 2 for an --order-by it does not know', function (): void {
    \expect(\refusedRun(['--order-by', 'sideways'])[0])->toBe(2);
});

// A configuration file is the run's description: missing or throwing,
// there is no run to make.
\it('exits 2 for a configuration file that is missing', function (): void {
    \expect(\refusedRun(['--configuration', 'nope.php'])[0])->toBe(2);
});

\it('exits 2 for a configuration file that does not load', function (): void {
    \expect(\refusedRun([], "<?php\n\nthrow new RuntimeException('cannot load');\n")[0])->toBe(2);
});

// A bootstrap that is not there was skipped without a word, and a suite
// that did not need it passed. Now it is refused, by its path.
\it('refuses a bootstrap that is not there, exit 2', function (): void {
    [$exit, $stdout] = \refusedRun(['--bootstrap', 'nope.php']);

    \expect($exit)->toBe(2);
    \expect($stdout)->toContain('Bootstrap "');
    \expect($stdout)->toContain('nope.php" does not exist.');
});

// An unknown suite name is no refusal of the command line: PHPUnit exits
// 1, and so does Crucible.
\it('exits 1 for an unknown --testsuite', function (): void {
    \expect(\refusedRun(['--testsuite', 'nope'])[0])->toBe(1);
});
