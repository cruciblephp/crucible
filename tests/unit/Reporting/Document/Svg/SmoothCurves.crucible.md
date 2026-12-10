# Smooth curves

S and T state no first control point. Each implies one: the previous curve's last control point
reflected through the current point, when the previous command was the same kind of curve, and
the current point itself otherwise (SVG 2, "The cubic Bézier curve commands" and "The quadratic
Bézier curve commands"). So each smooth command parses to the explicit curve it stands for.

```php
declare(strict_types=1);

use LucianoPereira\Crucible\Reporting\Document\Svg\SvgPathData;
```

After a Q, a T mirrors the Q's control point: (10,10) through (20,0) is (30,-10). A relative t
reads its end point from the current point, as every relative command does.

```php
it('reflects the previous quadratic control point for T', function (): void {
    $explicit = SvgPathData::parse('M0,0 Q10,10 20,0 Q30,-10 40,0');

    expect(SvgPathData::parse('M0,0 Q10,10 20,0 T40,0'))->toBe($explicit);
    expect(SvgPathData::parse('M0,0 Q10,10 20,0 t20,0'))->toBe($explicit);
});
```

After anything but a quadratic curve, a T's control point is the current point, so a cubic does
not lend its control point to a T, nor a quadratic to an S.

```php
it('takes the current point as the control point when no matching curve came before', function (): void {
    expect(SvgPathData::parse('M0,0 T10,0'))->toBe(SvgPathData::parse('M0,0 Q0,0 10,0'));
    expect(SvgPathData::parse('M0,0 L5,5 T10,0'))->toBe(SvgPathData::parse('M0,0 L5,5 Q5,5 10,0'));
    expect(SvgPathData::parse('M0,0 C0,10 10,10 10,0 T20,0'))->toBe(SvgPathData::parse('M0,0 C0,10 10,10 10,0 Q10,0 20,0'));
    expect(SvgPathData::parse('M0,0 Q10,10 20,0 S30,10 40,0'))->toBe(SvgPathData::parse('M0,0 Q10,10 20,0 C20,0 30,10 40,0'));
});
```

A run of smooth commands chains: each reflects the control point the one before it implied.

```php
it('chains a run of T and of S commands', function (): void {
    expect(SvgPathData::parse('M0,0 Q10,10 20,0 T40,0 T60,0'))
        ->toBe(SvgPathData::parse('M0,0 Q10,10 20,0 Q30,-10 40,0 Q50,10 60,0'));
    expect(SvgPathData::parse('M0,0 C0,10 10,10 10,0 S20,-10 20,0 S30,10 30,0'))
        ->toBe(SvgPathData::parse('M0,0 C0,10 10,10 10,0 C10,-10 20,-10 20,0 C20,10 30,10 30,0'));
});
```
