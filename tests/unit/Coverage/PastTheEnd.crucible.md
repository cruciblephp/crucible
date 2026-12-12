# Past the end

Xdebug reports a file's own implicit return one line past the file's last, and reports it executed
whenever the file loads inside a test (D-223). A 14-line class required inside its test measured 2
of 3 lines where it measures 1 of 2 when loaded before; on the panel, 239 of 267 `app/` files
carried the extra line, and their module floors were set on that count. A line past the file's last
holds nothing anyone wrote, so the line map drops it.

```php
declare(strict_types=1);

use LucianoPereira\Crucible\Coverage\DriverFactory;
use LucianoPereira\Crucible\Coverage\Lines;
use LucianoPereira\Crucible\Coverage\SourceAnalysis;
use LucianoPereira\Crucible\Coverage\XdebugDriver;
use LucianoPereira\Crucible\Tests\Support\TemporaryTree;

const PAST_THE_END_CLASS = <<<'PHP'
    <?php

    final class PastTheEndTwo
    {
        public function a(): int
        {
            return 1;
        }

        public function b(): int
        {
            return 2;
        }
    }

    PHP;

/** A 14-line class in a directory of its own, removed by the caller. */
function pastTheEndFile(): string
{
    $directory = sys_get_temp_dir() . '/crucible-past-the-end-' . uniqid();
    mkdir($directory);
    file_put_contents($directory . '/PastTheEndTwo.php', PAST_THE_END_CLASS);

    return $directory . '/PastTheEndTwo.php';
}
```

The file's last line is the last one holding anything; the newline that ends it opens no line of
code.

```php
it('knows the last line that holds anything', function (): void {
    expect(SourceAnalysis::parse(PAST_THE_END_CLASS)->lastLine)->toBe(14);
    expect(SourceAnalysis::parse("<?php\n\$a = 1;")->lastLine)->toBe(2);
    expect(SourceAnalysis::parse('')->lastLine)->toBe(0);
});
```

The line map drops a line past the last. The closing braces 8 and 13 go too, by the rule that a
brace measures nothing beside its method's statements; the statements stay, measured or missed.

```php
it('drops the line past the file and keeps the rest', function (): void {
    $file = pastTheEndFile();

    try {
        $lines = Lines::normalize([$file => [7 => 1, 8 => -2, 12 => -1, 13 => -2, 15 => 1]]);

        expect($lines[$file])->toBe([7 => 1, 12 => -1]);
    } finally {
        TemporaryTree::remove(dirname($file));
    }
});
```

Measured with Xdebug, the class required inside the window counts what it counts when loaded before
it: one of its two methods, two executable lines.

```php
it('measures a file loaded inside the window as one loaded before it', function (): void {
    $driver = DriverFactory::detect();

    if (!$driver instanceof XdebugDriver) {
        $this->markTestSkipped('Xdebug is not loaded in coverage mode.');
    }

    $file = pastTheEndFile();

    try {
        $driver->start();
        require_once $file;
        (new PastTheEndTwo())->a();
        // The driver keys a file by the path PHP loaded it under, which on
        // Windows may be the long form of a short temporary path.
        $lines = [];

        foreach ($driver->stop()->lines as $path => $measured) {
            if (realpath($path) === realpath($file)) {
                $lines = $measured;
            }
        }

        expect(array_keys(array_filter($lines, static fn (int $hits): bool => $hits !== -2)))->toBe([7, 12]);
        expect(max(array_keys($lines)))->toBeLessThanOrEqual(14);
    } finally {
        TemporaryTree::remove(dirname($file));
    }
});
```
