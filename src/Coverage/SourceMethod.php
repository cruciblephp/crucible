<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Coverage;

use function max;
use function sprintf;

/**
 * One method, with the line range a coverage map can be read against
 * and the cyclomatic complexity the CRAP index needs.
 */
final readonly class SourceMethod
{
    /**
     * @param string $parameters  each parameter as its type and name, comma-separated: what
     *                            {@see signature()} prints between the parentheses
     * @param string $returnType  the declared return type, empty when none is declared
     * @param int    $bodyLine    the line of the body's opening brace; 0 for none, read as
     *                            the start line
     */
    public function __construct(
        public string $name,
        public int $startLine,
        public int $endLine,
        public int $complexity,
        public string $visibility = 'public',
        public bool $static = false,
        public string $parameters = '',
        public string $returnType = '',
        public bool $byReference = false,
        public int $bodyLine = 0,
    ) {}

    /**
     * The method as the incumbent's reports name it: `&` when it returns
     * by reference, the name, each parameter's type and name, and the
     * return type. Defaults, modifiers and attributes are not part of it.
     */
    public function signature(): string
    {
        return sprintf(
            '%s%s(%s)%s',
            $this->byReference ? '&' : '',
            $this->name,
            $this->parameters,
            $this->returnType === '' ? '' : ': ' . $this->returnType,
        );
    }

    /**
     * The first line whose code is the method's own. A promoted
     * parameter is a line Xdebug reports as executed, but it belongs to
     * the signature, and the incumbent counts no statement before the
     * body; a body on the declaration line, `f() { return 1; }`, starts
     * on that line.
     */
    public function firstBodyLine(): int
    {
        return max($this->startLine, $this->bodyLine);
    }

    /**
     * How many of this method's executable lines there are, and how
     * many of them ran.
     *
     * @param array<int, int> $lines the file's coverage map: line => hits, -2 meaning not executable
     *
     * @return array{executable: int, executed: int}
     */
    public function counts(array $lines): array
    {
        $executable = 0;
        $executed   = 0;

        for ($line = $this->firstBodyLine(); $line <= $this->endLine; $line++) {
            if (!isset($lines[$line]) || $lines[$line] === -2) {
                continue;
            }

            $executable++;

            if ($lines[$line] > 0) {
                $executed++;
            }
        }

        return ['executable' => $executable, 'executed' => $executed];
    }

    /**
     * The percentage of this method's executable lines that ran.
     *
     * @param array<int, int> $lines the file's coverage map: line => hits, -2 meaning not executable
     */
    public function coverage(array $lines): float
    {
        $counts = $this->counts($lines);

        return $counts['executable'] === 0 ? 0.0 : 100 * $counts['executed'] / $counts['executable'];
    }

    /**
     * Covered as the incumbent counts a method: every executable line
     * ran. A method run in part is not covered, however much of it ran.
     *
     * @param array<int, int> $lines the file's coverage map: line => hits, -2 meaning not executable
     */
    public function fullyCovered(array $lines): bool
    {
        $counts = $this->counts($lines);

        return $counts['executable'] > 0 && $counts['executed'] === $counts['executable'];
    }

    /**
     * The CRAP index (Change Risk Anti-Patterns), on the spec's exact
     * curve: complexity alone once a method is essentially covered,
     * complexity squared and cubed away from it when it is not.
     *
     * @param array<int, int> $lines the file's coverage map: line => hits, -2 meaning not executable
     */
    public function crap(array $lines): float
    {
        $coverage = $this->coverage($lines);

        return match (true) {
            $coverage === 0.0 => $this->complexity ** 2 + $this->complexity,
            $coverage >= 95   => $this->complexity,
            default           => $this->complexity ** 2 * (1 - $coverage / 100) ** 3 + $this->complexity,
        };
    }
}
