<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Dialect\Pest;

/**
 * The default of a matcher argument the test may leave out, so the
 * matcher can tell "not given" from any value, null included.
 *
 * toHaveKey() and toHaveProperty() asked func_num_args(), which stopped
 * answering once Pest's trailing `$message` joined them: a call that
 * names only the message (`toHaveKey('a', message: 'm')`) counts the
 * skipped value as passed. Pest's own default here is `new Any`.
 */
enum Absent
{
    case Value;
}
