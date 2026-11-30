<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Compat\Migration;

use LucianoPereira\Crucible\Compat\ForeignNameUse;

use function array_reverse;
use function str_contains;
use function str_ends_with;
use function str_starts_with;
use function strlen;
use function strrpos;
use function substr;
use function substr_replace;

/**
 * `crucible migrate-names` (D-200): each declared foreign name in a project
 * file becomes the Crucible class the declaration answers it with, read
 * from the same map the aliases load. One splice per name, from the last
 * to the first so earlier offsets stay true; nothing else in the file moves.
 *
 * - An import keeps the short name the file's code uses:
 *   `use PHPUnit\Framework\ExpectationFailedException;` becomes
 *   `use LucianoPereira\Crucible\Assert\AssertionFailedError as ExpectationFailedException;`.
 *   An import that already says `as` keeps its alias.
 * - Any other reference is written fully qualified, so it means the same
 *   class in a namespaced file.
 * - A group import's prefix becomes the one Crucible namespace whose classes
 *   carry the same short names; without one it is reported, not rewritten.
 */
final readonly class NameRewriter
{
    /**
     * @param list<ForeignNameUse>                  $uses     found in $source, in source order
     * @param array<non-empty-string, class-string> $declared foreign name => Crucible class
     *
     * @return array{string, list<array{line: int, from: string, to: ?string}>} the source and each change; to is null where a name could not be rewritten
     */
    public static function rewrite(string $source, array $uses, array $declared): array
    {
        $changes = [];

        foreach (array_reverse($uses) as $use) {
            $to = self::replacement($use, $declared);

            if ($to !== null) {
                $source = substr_replace($source, $to, $use->offset, strlen($use->written));
            }

            $changes[] = ['line' => $use->line, 'from' => $use->written, 'to' => $to];
        }

        return [$source, array_reverse($changes)];
    }

    /**
     * @param array<non-empty-string, class-string> $declared
     */
    private static function replacement(ForeignNameUse $use, array $declared): ?string
    {
        if ($use->target === null) {
            $namespace = self::groupNamespace($use->name, $declared);

            return $namespace === null ? null : ($use->import ? $namespace : '\\' . $namespace);
        }

        if (!$use->import) {
            return '\\' . $use->target;
        }

        $short = self::short($use->name);

        return $use->aliased || self::short($use->target) === $short
            ? $use->target
            : $use->target . ' as ' . $short;
    }

    /**
     * The one Crucible namespace that answers every declared name under the
     * prefix with the same short name, or null.
     *
     * @param array<non-empty-string, class-string> $declared
     */
    private static function groupNamespace(string $prefix, array $declared): ?string
    {
        $namespace = null;

        foreach ($declared as $foreign => $target) {
            if (!str_starts_with($foreign, $prefix . '\\')) {
                continue;
            }

            $rest = substr($foreign, strlen($prefix) + 1);

            if (str_contains($rest, '\\') || !str_ends_with($target, '\\' . $rest)) {
                return null;
            }

            $candidate = substr($target, 0, -(strlen($rest) + 1));

            if ($namespace !== null && $candidate !== $namespace) {
                return null;
            }

            $namespace = $candidate;
        }

        return $namespace;
    }

    private static function short(string $name): string
    {
        $at = strrpos($name, '\\');

        return $at === false ? $name : substr($name, $at + 1);
    }
}
