<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Runner;

use LucianoPereira\Crucible\Filesystem\WorkingDirectory;
use LucianoPereira\Crucible\Test\TestDefinition;
use LucianoPereira\Crucible\Test\TestGroup;

use function array_filter;
use function array_values;
use function file_exists;
use function is_file;
use function preg_match;
use function sprintf;

/**
 * A test path with a line, `tests/Unit/FooTest.php:12` (D-201): the test an
 * editor's cursor is in. It selects, in that file, the tests declared on the
 * last test line at or above 12, so every dataset row of one test runs
 * together. The path is the plain file everywhere else in the run, so
 * discovery and the workers see what they always have.
 */
final readonly class TestLocation
{
    /**
     * @param non-empty-string $path as given
     * @param non-empty-string $file project-relative, as a TestId names it
     * @param positive-int     $line
     */
    private function __construct(
        public string $path,
        public string $file,
        public int $line,
    ) {}

    /**
     * The run's paths without their lines, and the locations they carried. A
     * path is a location only when it does not exist as given and the part
     * before `:N` is a file, so a file whose name ends in `:12` stays a path.
     *
     * @param list<non-empty-string> $paths
     *
     * @return array{list<non-empty-string>, list<self>}
     */
    public static function split(array $paths, WorkingDirectory $workingDirectory): array
    {
        $plain     = [];
        $locations = [];

        foreach ($paths as $path) {
            if (
                !file_exists($workingDirectory->absolute($path))
                && preg_match('/^(.+):([1-9]\d*)$/', $path, $match) === 1
                && is_file($workingDirectory->absolute($match[1]))
            ) {
                /** @var non-empty-string $file */
                $file = $match[1];
                /** @var positive-int $line */
                $line     = (int) $match[2];
                $relative = WorkingDirectory::portable($workingDirectory->relative($workingDirectory->absolute($file)));

                if ($relative !== '') {
                    $plain[]     = $file;
                    $locations[] = new self($path, $relative, $line);

                    continue;
                }
            }

            $plain[] = $path;
        }

        return [$plain, $locations];
    }

    /**
     * The groups narrowed to the located tests; tests in files no location
     * names are left as they were. A location that selects nothing is named.
     *
     * @param list<TestGroup> $groups
     * @param list<self>      $locations
     *
     * @return list<TestGroup>|non-empty-string the groups, or why a location selects nothing
     */
    public static function select(array $groups, array $locations): array|string
    {
        if ($locations === []) {
            return $groups;
        }

        $lines = [];

        foreach ($locations as $location) {
            $line = self::declaredAtOrAbove($groups, $location);

            if ($line === null) {
                return sprintf('No test is declared at or above line %d of %s.', $location->line, $location->file);
            }

            $lines[$location->file][$line] = true;
        }

        $selected = [];

        foreach ($groups as $group) {
            $tests = array_values(array_filter(
                $group->tests,
                static fn(TestDefinition $test): bool => !isset($lines[$test->id->file])
                    || ($test->line !== null && isset($lines[$test->id->file][$test->line])),
            ));

            if ($tests !== []) {
                $selected[] = new TestGroup($group->name, $tests, $group->beforeAll, $group->afterAll);
            }
        }

        return $selected;
    }

    /**
     * @param list<TestGroup> $groups
     */
    private static function declaredAtOrAbove(array $groups, self $location): ?int
    {
        $best = null;

        foreach ($groups as $group) {
            foreach ($group->tests as $test) {
                if ($test->id->file !== $location->file || $test->line === null || $test->line > $location->line) {
                    continue;
                }

                if ($best === null || $test->line > $best) {
                    $best = $test->line;
                }
            }
        }

        return $best;
    }
}
