<?php

declare(strict_types=1);

namespace Beta;

final class Promoted
{
    public function __construct(
        public readonly int $a,
        private string $b = 'x',
    ) {
        $this->b .= 'y';
    }

    public function b(): string
    {
        return $this->b;
    }
}
