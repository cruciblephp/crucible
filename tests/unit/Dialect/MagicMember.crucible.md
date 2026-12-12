# Magic member

A higher-order member read is `$value->$key ?? null`, as Pest 5.4.0's `retrieve()` writes it, so a
property served through `__get` reads as its value (D-222). `member()` asked `property_exists()`
first, which is false for a magic property, and read it as null: `expect($response)->headers` was
null.

```php
declare(strict_types=1);

final class ServedMagic
{
    public function __get(string $name): string
    {
        return 'served ' . $name;
    }

    public function __isset(string $name): bool
    {
        return $name !== 'absent';
    }
}

final class OffsetAndMagic implements ArrayAccess
{
    public function __get(string $name): string
    {
        return 'property';
    }

    public function __isset(string $name): bool
    {
        return $name === 'both';
    }

    public function offsetExists(mixed $offset): bool
    {
        return true;
    }

    public function offsetGet(mixed $offset): string
    {
        return 'offset';
    }

    public function offsetSet(mixed $offset, mixed $value): void {}

    public function offsetUnset(mixed $offset): void {}
}
```

```php
it('reads a property served through __get', function (): void {
    expect(new ServedMagic())->headers->toBe('served headers');
});
```

`__isset` is asked first, so a magic property it denies is null, as a missing one is.

```php
it('reads a property __isset denies as null', function (): void {
    expect(new ServedMagic())->absent->toBeNull();
});
```

On an `ArrayAccess` object the property wins where there is one, and the offset is still read where
there is none.

```php
it('prefers a served property to an offset, and falls back to the offset', function (): void {
    expect(new OffsetAndMagic())->both->toBe('property');
    expect(new OffsetAndMagic())->other->toBe('offset');
});
```
