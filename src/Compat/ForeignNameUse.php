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

use const T_AS;
use const T_CURLY_OPEN;
use const T_DOLLAR_OPEN_CURLY_BRACES;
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
 * a bare imported name (`use Mockery;`), and a trait used in a class body. Strings
 * and comments are not names.
 */
final readonly class ForeignNameUse
{
    /**
     * @param non-empty-string $file
     * @param non-empty-string $name    the foreign name, without a leading separator
     * @param ?class-string    $target  the Crucible class the declaration answers it with; null for a group prefix
     * @param int              $offset  the byte where the name starts, as written
     * @param non-empty-string $written the name as written, a leading separator included
     * @param bool             $import  a top-level `use` import, where a name is written unqualified
     * @param bool             $aliased the import already says `as`, so its short name is the alias
     */
    public function __construct(
        public string $file,
        public int $line,
        public string $name,
        public ?string $target,
        public int $offset,
        public string $written,
        public bool $import,
        public bool $aliased,
    ) {}

    /**
     * Every use of a declared name in the file, in source order.
     *
     * @param non-empty-string                      $file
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

        return self::inSource($file, $source, $declared);
    }

    /**
     * @param non-empty-string                      $file
     * @param array<non-empty-string, class-string> $declared
     *
     * @return list<self>
     */
    public static function inSource(string $file, string $source, array $declared): array
    {
        $tokens = array_values(PhpToken::tokenize($source));
        $count  = count($tokens);
        $uses   = [];
        $depth  = 0;

        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];

            if ($token->text === '{' || $token->is([T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) {
                $depth++;

                continue;
            }

            if ($token->text === '}') {
                $depth--;

                continue;
            }

            if (!$token->is([T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_STRING])) {
                continue;
            }

            $name    = ltrim($token->text, '\\');
            $written = $token->text;

            if ($name === '' || $written === '') {
                continue;
            }

            $afterUse = self::previous($tokens, $i)?->is(T_USE) ?? false;

            // A bare name is a foreign one only where it is imported:
            // elsewhere it resolves against the file's own namespace.
            if ($token->is(T_STRING) && !$afterUse) {
                continue;
            }

            $import  = $afterUse && $depth === 0;
            $aliased = $import && (self::next($tokens, $i)?->is(T_AS) ?? false);

            if (isset($declared[$name])) {
                $uses[] = new self($file, $token->line, $name, $declared[$name], $token->pos, $written, $import, $aliased);

                continue;
            }

            if (self::opensGroup($tokens, $i) && array_any($declared, static fn(string $target, string $foreign): bool => str_starts_with($foreign, $name . '\\'))) {
                $uses[] = new self($file, $token->line, $name, null, $token->pos, $written, $import, false);
            }
        }

        return $uses;
    }

    /**
     * @param list<PhpToken> $tokens
     */
    private static function previous(array $tokens, int $at): ?PhpToken
    {
        for ($i = $at - 1; $i >= 0; $i--) {
            if (!$tokens[$i]->is(T_WHITESPACE)) {
                return $tokens[$i];
            }
        }

        return null;
    }

    /**
     * @param list<PhpToken> $tokens
     */
    private static function next(array $tokens, int $at): ?PhpToken
    {
        $count = count($tokens);

        for ($i = $at + 1; $i < $count; $i++) {
            if (!$tokens[$i]->is(T_WHITESPACE)) {
                return $tokens[$i];
            }
        }

        return null;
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
