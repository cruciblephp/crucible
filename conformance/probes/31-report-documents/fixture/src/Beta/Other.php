<?php

declare(strict_types=1);

namespace Beta;

final class Other
{
    public function covered(): string
    {
        return 'yes';
    }

    public function uncovered(): string
    {
        return 'no';
    }

    public function alsoUncovered(): string
    {
        return 'no';
    }

    public static function list(): array
    {
        return [];
    }
}
