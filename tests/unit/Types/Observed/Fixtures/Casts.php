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
 * A template declared on an interface, as Laravel's CastsAttributes
 * declares TGet: an implementing method inherits `@return TGet` without
 * the template ever appearing on its own class.
 *
 * @template TGet
 */
interface Casts
{
    /** @return TGet */
    public function get(): mixed;
}
