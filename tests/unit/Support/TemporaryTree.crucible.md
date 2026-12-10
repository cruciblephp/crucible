# Removing a temporary tree

The tests that write under the system temporary directory remove what they wrote through one
helper. It takes a file, a link or a whole tree, and a path that does not exist is already gone.

```php
declare(strict_types=1);

use LucianoPereira\Crucible\Tests\Support\TemporaryTree;
```

A tree goes with everything in it, however deep.

```php
it('removes a nested tree', function (): void {
    $root = sys_get_temp_dir() . '/crucible-tree-' . bin2hex(random_bytes(6));
    mkdir($root . '/a/b', 0o777, true);
    file_put_contents($root . '/top.txt', 'x');
    file_put_contents($root . '/a/b/deep.txt', 'x');

    TemporaryTree::remove($root);

    expect(file_exists($root))->toBeFalse();
});
```

A missing path is not an error: a test removes in tearDown whether or not its body got as far as
writing.

```php
it('treats a missing path as removed', function (): void {
    $root = sys_get_temp_dir() . '/crucible-tree-' . bin2hex(random_bytes(6));

    TemporaryTree::remove($root);

    expect(file_exists($root))->toBeFalse();
});
```

A read-only file goes too, as git leaves its objects.

```php
it('removes a read-only file', function (): void {
    $root = sys_get_temp_dir() . '/crucible-tree-' . bin2hex(random_bytes(6));
    mkdir($root);
    file_put_contents($root . '/object', 'x');
    chmod($root . '/object', 0o444);

    TemporaryTree::remove($root);

    expect(file_exists($root))->toBeFalse();
});
```

A link inside the tree is removed, never followed: the directory it points at, and what is in it,
stay where they were.

```php
it('removes a link to a directory without touching its target', function (): void {
    $root   = sys_get_temp_dir() . '/crucible-tree-' . bin2hex(random_bytes(6));
    $target = $root . '-target';
    mkdir($root);
    mkdir($target);
    file_put_contents($target . '/kept.txt', 'x');
    symlink($target, $root . '/link');

    TemporaryTree::remove($root);

    expect(file_exists($root))->toBeFalse();
    expect(file_get_contents($target . '/kept.txt'))->toBe('x');

    unlink($target . '/kept.txt');
    rmdir($target);
})->skipOnWindows();
```
