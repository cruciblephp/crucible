<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

/*
 * Opt-in bootstrap for the Mockery-name aliases, the twin of
 * phpunit-aliases.php: requiring this file loads them unconditionally, for a
 * bootstrap that knows what it wants. Crucible's own analysis is one: its
 * fixtures and alias tests stand for a project that declares
 * ->mockeryCompatibility(), while its crucible.php declares nothing (D-206).
 */

use LucianoPereira\Crucible\Compat\MockeryCompatibility;

if (!\class_exists(\Mockery::class)) {
    MockeryCompatibility::load();
}
