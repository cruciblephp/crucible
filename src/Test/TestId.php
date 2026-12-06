<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Test;

use function hash;
use function preg_match;
use function strpos;
use function substr;

/**
 * Dialect-neutral, stable test identity (DESIGN.md D-008/D-010).
 *
 * A test is identified by the file that declares it, the name it is
 * declared under inside that file (a method name, a description — the
 * dialect frontend decides), and an optional dataset key. No class or
 * method semantics leak into the engine.
 *
 * The string form is what appears on the event stream; the hash is the
 * stable basis for `--partition hash:m/n` sharding: adding or removing
 * tests never moves other tests between shards.
 */
final readonly class TestId
{
    /**
     * @param non-empty-string $file    project-relative path of the declaring file
     * @param non-empty-string $name    declared name within the file
     * @param ?non-empty-string $dataset dataset row key, when parameterized
     * @param ?non-empty-string $anchor  the test file inside a multi-file document (D-211), else null
     */
    public function __construct(
        public string $file,
        public string $name,
        public ?string $dataset = null,
        public ?string $anchor = null,
    ) {}

    /**
     * @return non-empty-string
     */
    public function toString(): string
    {
        return $this->file
            . ($this->anchor !== null ? '#' . $this->anchor : '')
            . '::' . $this->name
            . ($this->dataset !== null ? '#' . $this->dataset : '');
    }

    /**
     * Inverse of toString(), for consumers that receive ids over the
     * event stream (the supervisor reading worker output). Returns
     * null for a string that no toString() could have produced.
     *
     * @crucible expect(TestId::fromString('a.php::sums#row 1')?->dataset)->toBe('row 1')
     * @crucible expect(TestId::fromString('no separator'))->toBeNull()
     * @crucible expect(TestId::fromString('a.md#cart::sums')?->anchor)->toBe('cart')
     */
    public static function fromString(string $id): ?self
    {
        $separator = strpos($id, '::');

        if ($separator === false || $separator === 0) {
            return null;
        }

        $file   = substr($id, 0, $separator);
        $rest   = substr($id, $separator + 2);
        $anchor = null;
        $hash   = strpos($file, '#');

        if ($hash !== false) {
            $anchor = substr($file, $hash + 1);
            $file   = substr($file, 0, $hash);

            if ($file === '' || $anchor === '' || preg_match('/^[a-z0-9-]+$/', $anchor) !== 1) {
                return null;
            }
        }

        $marker  = strpos($rest, '#');
        $name    = $marker === false ? $rest : substr($rest, 0, $marker);
        $dataset = $marker === false ? null : substr($rest, $marker + 1);

        if ($name === '' || $dataset === '') {
            return null;
        }

        return new self($file, $name, $dataset, $anchor);
    }

    /**
     * @return non-empty-string
     */
    public function hash(): string
    {
        return hash('xxh3', $this->toString());
    }

    public function equals(self $other): bool
    {
        return $this->toString() === $other->toString();
    }
}
