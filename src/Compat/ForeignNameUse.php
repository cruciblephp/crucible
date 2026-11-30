<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Compat;

use PhpToken;

use function array_any;
use function array_values;
use function count;
use function file_get_contents;
use function is_string;
use function ltrim;
use function str_starts_with;

use const T_NAME_FULLY_QUALIFIED;
use const T_NAME_QUALIFIED;
use const T_NS_SEPARATOR;
use const T_STRING;
use const T_USE;
use const T_WHITESPACE;

/**
 * Where a project's own file names a foreign name the configuration
 * declares (D-200). The declaration is for code the project cannot edit;
 * the project's own code imports Crucible's classes, so a use of the
 * foreign name there is a migration left half done.
 *
 * A token scan, nothing executes: an import (`use PHPUnit\Framework\TestCase;`),
 * a qualified reference (`\PHPUnit\Framework\Assert::assertTrue()`), a group
 * import whose prefix holds declared names (`use PHPUnit\Framework\Attributes\{Test}`),
 * and a bare imported name (`use Mockery;`). Strings and comments are not names.
 */
final readonly class ForeignNameUse
{
    /**
     * @param non-empty-string                $name   the foreign name as written, without a leading separator
     * @param ?class-string                   $target the Crucible class the declaration answers it with; null for a group prefix
     */
    public function __construct(
        public string $file,
        public int $line,
        public string $name,
        public ?string $target,
    ) {}

    /**
     * Every use of a declared name in the file, in source order.
     *
     * @param array<non-empty-string, class-string> $declared foreign name => Crucible class
     *
     * @return list<self>
     */
    public static function in(string $file, array $declared): array
    {
        $source = @file_get_contents($file);

        if (!is_string($source) || $declared === []) {
            return [];
        }

        $tokens = array_values(PhpToken::tokenize($source));
        $count  = count($tokens);
        $uses   = [];

        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];

            if (!$token->is([T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_STRING])) {
                continue;
            }

            $name = ltrim($token->text, '\\');

            if ($name === '') {
                continue;
            }

            // A bare name is a foreign one only where it is imported:
            // elsewhere it resolves against the file's own namespace.
            if ($token->is(T_STRING) && !self::afterUse($tokens, $i)) {
                continue;
            }

            if (isset($declared[$name])) {
                $uses[] = new self($file, $token->line, $name, $declared[$name]);

                continue;
            }

            if (self::opensGroup($tokens, $i) && array_any($declared, static fn(string $target, string $foreign): bool => str_starts_with($foreign, $name . '\\'))) {
                $uses[] = new self($file, $token->line, $name, null);
            }
        }

        return $uses;
    }

    /**
     * @param list<PhpToken> $tokens
     */
    private static function afterUse(array $tokens, int $at): bool
    {
        for ($i = $at - 1; $i >= 0; $i--) {
            if ($tokens[$i]->is(T_WHITESPACE)) {
                continue;
            }

            return $tokens[$i]->is(T_USE);
        }

        return false;
    }

    /**
     * `Prefix\{` — the name is the prefix of a group import.
     *
     * @param list<PhpToken> $tokens
     */
    private static function opensGroup(array $tokens, int $at): bool
    {
        return isset($tokens[$at + 2])
            && $tokens[$at + 1]->is(T_NS_SEPARATOR)
            && $tokens[$at + 2]->text === '{';
    }
}
