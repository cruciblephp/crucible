<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Tests\Types\Observed\Fixtures;

/**
 * Docblocks that hold, each once read as contradicted. Only ever loaded
 * through ObservedTypes.crucible.md, rewritten with the probes.
 *
 * @implements Casts<string>
 */
final class Shelf implements Casts
{
    public function get(): string
    {
        return 'tea';
    }

    /** @param 'wiki.sections'|'wiki.pages' $key */
    public function section(string $key): string
    {
        return $key;
    }

    public function check(string $column): string
    {
        return " CHECK ({$column})";
    }
}
