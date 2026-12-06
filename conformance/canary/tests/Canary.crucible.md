# Canary

Five tests whose outcomes are known without running any of Crucible: what `conformance/canary.php`
holds Crucible's report to (D-209). The run's exit code is 2, since an error outranks a failure.

A true assertion passes:

```php
it('passes', function (): void {
    expect(2 + 2)->toBe(4);
});
```

A false one fails:

```php
it('fails on an assertion', function (): void {
    expect('actual')->toBe('expected');
});
```

An exception the test did not expect is an error, not a failure:

```php
it('errors on an exception nobody expected', function (): void {
    throw new RuntimeException('boom');
});
```

An exception the test expects and never gets fails it:

```php
it('fails when an expected exception is never thrown', function (): void {
})->throws(RuntimeException::class);
```

## Second file

A second test file of the same document, so the canary also proves a document's anchor ids
reach the event stream.

```php
it('passes in a second file', function (): void {
    expect(true)->toBeTrue();
});
```
