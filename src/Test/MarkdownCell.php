<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Test;

/**
 * One test file of a Markdown document (D-211): a heading node's own code fences, or the fences
 * after an `@file` marker inside one heading, with the language its fences name and the anchor
 * its id carries when the document holds more than one.
 */
final readonly class MarkdownCell
{
    /**
     * @param non-empty-string $anchor   stable, id-safe: `[a-z0-9-]+`, unique in the document
     * @param string           $heading  the heading the test file sits under, '' for the root
     * @param non-empty-string $language the code fence's first info word, lowercased
     * @param list<array{start: int, end: int, indent: int}> $fences 0-based, inclusive code lines
     */
    public function __construct(
        public string $anchor,
        public string $heading,
        public string $language,
        public array $fences,
    ) {}
}
