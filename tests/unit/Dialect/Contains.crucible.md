# Contains

`toContain()` reads a string by substring and anything iterable by membership; `toContainEqual()`
reads only an iterable, by loose equality. Every verdict below was measured by executing Pest
5.1.1, in both forms, before it was written here.

```php
declare(strict_types=1);

use LucianoPereira\Crucible\Assert\AssertionFailedError;
use LucianoPereira\Crucible\Dialect\Pest\Expectation;
use LucianoPereira\Crucible\Dialect\Pest\InvalidExpectationValue;

/** @return list<mixed> */
function neitherStringNorIterable(): array
{
    return [5, 1.5, true, null, new stdClass(), new class {
        public function __toString(): string
        {
            return 'a1';
        }
    }];
}
```

A subject that is neither a string nor iterable is declined, in both forms. Answering `false`
instead let `->not` turn the refusal into a pass, so `expect(5)->not->toContain(1)` went green where
the incumbent errors (D-104). A Stringable is declined too: the guard is on the string itself.

```php
it('declines toContain on a subject that is neither a string nor iterable, in both forms', function (): void {
    foreach (neitherStringNorIterable() as $subject) {
        expect(fn () => (new Expectation($subject))->toContain(1))
            ->toThrow(InvalidExpectationValue::class, 'value of type [iterable]');
        expect(fn () => (new Expectation($subject))->not->toContain(1))
            ->toThrow(InvalidExpectationValue::class, 'value of type [iterable]');
    }
});
```

The check runs once per needle, so with no needle there is nothing to decline: the call passes, and
its negation fails.

```php
it('asks nothing of the subject when toContain has no needle', function (): void {
    expect(5)->toContain();
    expect(fn () => (new Expectation(5))->not->toContain())->toThrow(AssertionFailedError::class);
});
```

`toContainEqual()` declines before it looks at any needle, and it declines a string as well.

```php
it('declines toContainEqual on any non-iterable, a string included, with or without a needle', function (): void {
    foreach ([...neitherStringNorIterable(), 'a1'] as $subject) {
        expect(fn () => (new Expectation($subject))->toContainEqual())
            ->toThrow(InvalidExpectationValue::class, 'value of type [iterable]');
        expect(fn () => (new Expectation($subject))->not->toContainEqual('z'))
            ->toThrow(InvalidExpectationValue::class, 'value of type [iterable]');
    }
});
```

In a string the needle is read through the same cast the cast family reads a subject with: an int, a
float, `true` and `null` are found by their rendering, an array is looked for as `'Array'`.

```php
it('reads the needle through the cast when the subject is a string', function (): void {
    expect('a1')->toContain(1, true, null, '');
    expect('1.5x')->toContain(1.5);
    expect('a1')->not->toContain(1.5);
    expect('a1')->not->toContain([1]);
});
```

A needle PHP cannot render has no reading in a string. The incumbent dies with PHP's own `Error`;
declining gives the same answer, which is none, so `->not` cannot pass it (D-105).

```php
it('declines a needle that cannot be read as a string, in both forms', function (): void {
    expect(fn () => (new Expectation('a1'))->toContain(new stdClass()))
        ->toThrow(InvalidExpectationValue::class, 'needle that can be read as a string');
    expect(fn () => (new Expectation('a1'))->not->toContain(new stdClass()))
        ->toThrow(InvalidExpectationValue::class, 'needle that can be read as a string');
});
```

Under `->each` every item is the subject, so a list of strings is searched string by string and an
item that is neither is declined.

```php
it('lets each item choose its reading under each', function (): void {
    expect(['abc', 'xbz'])->each->toContain('b');
    expect(['abc', 'xbz'])->each->not->toContain('q');
    expect(['a1', 'b1'])->each->toContain(1);
    expect([[1], [1, 2]])->each->toContain(1);
    expect(fn () => (new Expectation([5, 6]))->each->toContain(1))
        ->toThrow(InvalidExpectationValue::class, 'value of type [iterable]');
    expect(fn () => (new Expectation([5, 6]))->each->not->toContain(1))
        ->toThrow(InvalidExpectationValue::class, 'value of type [iterable]');
    expect(fn () => (new Expectation([5]))->each->toContainEqual())
        ->toThrow(InvalidExpectationValue::class, 'value of type [iterable]');
});
```

Membership stays by identity for `toContain()` and by equality for `toContainEqual()`.

```php
it('keeps identity for toContain and equality for toContainEqual', function (): void {
    expect([1])->not->toContain('1');
    expect([1])->toContainEqual('1');
    expect(new ArrayObject([1]))->toContain(1);
});
```
