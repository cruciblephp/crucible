<?php

declare(strict_types=1);

namespace Alpha;

use Beta\Other;

final class Shapes
{
    public function __construct(private readonly int $seed = 0)
    {
        $this->check();
    }

    public function plain()
    {
        return $this->seed;
    }

    public function typed(int $a, ?string $b = null, int|float ...$rest): int
    {
        return $a + \count($rest);
    }

    public static function make(array &$into, bool $flag = true): static
    {
        $into[] = $flag;

        return new static();
    }

    public function half(bool $a, bool $b): int
    {
        $x = 0;
        if ($a) {
            return 1 + $x;
        }
        if ($b) {
            return 2;
        }
        return 3;
    }

    public function twoFifths(bool $a): int
    {
        $x = 0;
        if ($a) {
            return 1 + $x;
        }
        $x++;
        return $x;
    }

    public function threeEighths(bool $a): int
    {
        $x = 1;
        if ($a) {
            return $x;
        }
        $x++;
        $x++;
        $x++;
        $x++;
        return $x;
    }

    public function &byReference(\Countable&\Traversable $both, (\Countable&\Traversable)|null $either, Other $other, ?\DateTimeInterface $at = null): ?Other
    {
        static $none = null;

        return $none;
    }

    public function spaced(
        #[\SensitiveParameter] \DateTimeInterface $plain,
        int | null $spaced,
        \Countable|null $union,
        ?self $me,
        int &...$rest,
    ): self {
        return $this;
    }

    public function oneLine(): int { return 1; }

    private function check(): void
    {
    }

    protected function never(string $why = 'unused'): void
    {
        echo $why;
    }
}
