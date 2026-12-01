# Rows

A test file in Markdown (D-208): its `php` blocks are the code, in order, as one file.

```php
it('first', function (): void {
    expect(1)->toBe(1);
});
```

A `text` block is prose, whatever it holds:

```text
it('not a test', function (): void {});
```

```php
test('second', function (int $n): void {
    expect($n)->toBeInt();
})->with([1, 2]);
```

`__DIR__` is the Markdown's own directory:

```php
it('reads beside itself', function (): void {
    expect(is_file(__DIR__ . '/Rows.crucible.md'))->toBeTrue();
});
```
