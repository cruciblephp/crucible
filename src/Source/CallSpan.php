<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Source;

use PhpToken;

use const T_WHITESPACE;

/**
 * Where a call's argument list lies in a token stream: its opening and
 * matching closing parenthesis, and the commas at its own depth.
 * Strings and heredocs are single tokens, so their contents cannot
 * mislead the depth count; brackets nest as parentheses do.
 */
final readonly class CallSpan
{
    /** @param list<int> $commas the indices of the top-level commas, in order */
    private function __construct(
        public int $open,
        public int $close,
        public array $commas,
    ) {}

    /**
     * The span of the call whose name is the token at `$name`, or null
     * when no parenthesis follows the name across only whitespace or
     * the list never closes.
     *
     * @param array<PhpToken> $tokens
     */
    public static function at(array $tokens, int $count, int $name): ?self
    {
        $open = null;

        for ($i = $name + 1; $i < $count; $i++) {
            if ($tokens[$i]->text === '(') {
                $open = $i;

                break;
            }

            if (!$tokens[$i]->is(T_WHITESPACE)) {
                return null;
            }
        }

        if ($open === null) {
            return null;
        }

        $depth  = 0;
        $commas = [];

        for ($scan = $open; $scan < $count; $scan++) {
            $text = $tokens[$scan]->text;

            if ($text === '(' || $text === '[') {
                $depth++;
            } elseif ($text === ')' || $text === ']') {
                $depth--;

                if ($depth === 0) {
                    return new self($open, $scan, $commas);
                }
            } elseif ($text === ',' && $depth === 1) {
                $commas[] = $scan;
            }
        }

        return null;
    }

    /**
     * The source text of the tokens from `$from` to `$to`, both included.
     *
     * @param array<PhpToken> $tokens
     */
    public static function text(array $tokens, int $from, int $to): string
    {
        $text = '';

        for ($i = $from; $i <= $to; $i++) {
            $text .= $tokens[$i]->text;
        }

        return $text;
    }
}
