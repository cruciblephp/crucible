# Gate timeout

A command gate that runs past its deadline is ended with everything it started, and the run gets
its verdict within the deadline and a one-second grace. Both cases run a real shell, so they are
POSIX only.

```php
declare(strict_types=1);

use LucianoPereira\Crucible\Extension\CommandGate;
use LucianoPereira\Crucible\Extension\CommandGateRunner;
use LucianoPereira\Crucible\Filesystem\WorkingDirectory;
```

Terminating the command alone left what it started running. A shell's background job wrote its
file two seconds after the "timed out" verdict.

```php
it('ends what a timed-out command started', function (): void {
    if (PHP_OS_FAMILY === 'Windows') {
        $this->markTestSkipped('a POSIX shell and its process tree');
    }

    $marker = sys_get_temp_dir() . '/crucible-gate-timeout-' . getmypid();
    @unlink($marker);

    $status = (new CommandGateRunner())->run(
        new CommandGate('slow', ['sh', '-c', '(sleep 2; touch ' . escapeshellarg($marker) . ') & wait'], timeout: 1),
        new WorkingDirectory(sys_get_temp_dir()),
    );

    usleep(2_500_000);

    expect($status->timedOut)->toBeTrue();
    expect(file_exists($marker))->toBeFalse();
    @unlink($marker);
});
```

`proc_close()` waits for the command to exit, so one that ignored SIGTERM held the run for its whole
length: six seconds for a one-second timeout, measured. After the grace it is killed.

```php
it('kills a timed-out command that ignores SIGTERM', function (): void {
    if (PHP_OS_FAMILY === 'Windows') {
        $this->markTestSkipped('POSIX signals');
    }

    $started = hrtime(true);
    $status  = (new CommandGateRunner())->run(
        new CommandGate('stubborn', ['sh', '-c', 'trap "" TERM; sleep 6'], timeout: 1),
        new WorkingDirectory(sys_get_temp_dir()),
    );

    expect($status->timedOut)->toBeTrue();
    expect((hrtime(true) - $started) / 1e9)->toBeLessThan(4.0);
});
```
