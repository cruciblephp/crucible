<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Test;

use LucianoPereira\Crucible\Exceptions\ConfigurationException;
use PhpToken;

use function basename;
use function dirname;
use function explode;
use function file_get_contents;
use function file_put_contents;
use function hash;
use function hash_file;
use function implode;
use function is_dir;
use function is_file;
use function min;
use function mkdir;
use function preg_match;
use function rename;
use function sprintf;
use function str_ends_with;
use function strlen;
use function strspn;
use function substr;
use function sys_get_temp_dir;
use function trim;
use function uniqid;
use function var_export;

use const DIRECTORY_SEPARATOR;
use const T_DIR;
use const T_FILE;

/**
 * A crucible-dialect test file written in Markdown (D-208), or a directory's suite scope
 * written in Markdown (D-210), compiled to the PHP the dialect loads: its `php` blocks, in
 * order, as one file, every other line blank so each code line keeps its number in the
 * Markdown, and `__DIR__` and `__FILE__` the Markdown's own.
 */
final class MarkdownSource
{
    /** The suffix that names the crucible dialect in Markdown, as `.crucible.php` names it in PHP. */
    public const string SUFFIX = '.crucible.md';

    /** Whether `$file` names a Markdown test file. */
    public static function isMarkdown(string $file): bool
    {
        return str_ends_with($file, self::SUFFIX);
    }

    /**
     * The name of a directory's suite scope written in Markdown (D-210), as `Pest.php` names one
     * in PHP. It does not end in {@see SUFFIX}, so discovery never takes it for a test file.
     */
    public const string SCOPE = 'crucible.md';

    /** Whether `$file` names a suite scope written in Markdown. */
    public static function isScope(string $file): bool
    {
        return basename($file) === self::SCOPE;
    }

    /** Whether `$file` is Markdown that compiles to PHP: a test file or a scope. */
    public static function compiles(string $file): bool
    {
        return self::isMarkdown($file) || self::isScope($file);
    }

    /**
     * A directory's suite scope (D-033, D-210): its `Pest.php`, or its `crucible.md`, or null. A
     * directory with both is refused: two scopes for one directory apply in an order nobody chose.
     *
     * @param non-empty-string $directory
     *
     * @return ?non-empty-string
     */
    public static function scopeIn(string $directory): ?string
    {
        $php      = $directory . DIRECTORY_SEPARATOR . 'Pest.php';
        $markdown = $directory . DIRECTORY_SEPARATOR . self::SCOPE;

        return match (true) {
            is_file($php) && is_file($markdown) => throw new ConfigurationException(sprintf('%s has both a Pest.php and a %s: a directory has one suite scope, so keep one.', $directory, self::SCOPE)),
            is_file($php)                       => $php,
            is_file($markdown)                  => $markdown,
            default                             => null,
        };
    }

    /**
     * The compiled file for `$file`, in the system temp directory and named by the content's
     * hash, so every worker of a run compiles one file once and an edit makes a new one.
     *
     * @param non-empty-string $file absolute path of the `.md`
     *
     * @return non-empty-string
     */
    public static function compiled(string $file): string
    {
        $markdown = file_get_contents($file);

        if ($markdown === false) {
            throw new ConfigurationException(sprintf('%s could not be read.', $file));
        }

        // The compiler is part of the key: a fixed compile must never reuse what an older one wrote.
        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'crucible-markdown';
        $target    = $directory . DIRECTORY_SEPARATOR . hash('xxh128', self::compiler() . "\0" . $file . "\0" . $markdown) . '.php';

        if (is_file($target)) {
            return $target;
        }

        if (!is_dir($directory) && !@mkdir($directory, 0o777, true) && !is_dir($directory)) {
            throw new ConfigurationException(sprintf('%s could not be created for %s.', $directory, $file));
        }

        // Written whole, then renamed: two workers compiling at once each rename a complete file.
        $partial = $target . '.' . uniqid('', true);

        if (file_put_contents($partial, self::compile($markdown, $file)) === false || !@rename($partial, $target)) {
            throw new ConfigurationException(sprintf('%s could not be compiled into %s.', $file, $directory));
        }

        return $target;
    }

    private static ?string $compilerHash = null;

    /** This compiler's own hash, read once per process. */
    private static function compiler(): string
    {
        if (self::$compilerHash === null) {
            $hash = hash_file('xxh128', __FILE__);

            if ($hash === false) {
                throw new ConfigurationException(sprintf('%s could not be read to key the compiled Markdown.', __FILE__));
            }

            self::$compilerHash = $hash;
        }

        return self::$compilerHash;
    }

    /**
     * The PHP for a Markdown test file: line N of the result is line N of the Markdown when it is
     * code in a `php` block, and blank otherwise; line 1 is `<?php`.
     */
    public static function compile(string $markdown, string $file): string
    {
        $lines = explode("\n", $markdown);
        $out   = [];
        $fence = null;

        foreach ($lines as $line) {
            $line = self::withoutReturn($line);

            if ($fence === null) {
                $out[] = '';
                $open  = self::opening($line);

                if ($open !== null) {
                    $fence = $open;
                }

                continue;
            }

            if (self::closes($line, $fence)) {
                $out[] = '';
                $fence = null;

                continue;
            }

            $code = $fence['php'] ? self::unindented($line, $fence['indent']) : '';

            // A block's own open tag, its first code line, is the reader's, for a block copied as it is; the file
            // has one. A `<?php` further down is the code's: a script a test writes from a nowdoc starts with one.
            $opens = $fence['php'] && !$fence['started'] && trim($code) === '<?php';

            if (trim($code) !== '') {
                $fence['started'] = true;
            }

            $out[] = $opens ? '' : $code;
        }

        $out[0] = '<?php';

        return self::withMarkdownPlace(implode("\n", $out), $file);
    }

    /**
     * A CommonMark fence opening: up to three spaces, then three or more backticks or tildes,
     * then the info string. A backtick fence's info string holds no backtick.
     *
     * @return array{char: string, length: int, indent: int, php: bool, started: bool}|null
     */
    private static function opening(string $line): ?array
    {
        if (preg_match('/^( {0,3})(`{3,}|~{3,})(.*)$/', $line, $match) !== 1) {
            return null;
        }

        $char = $match[2][0];

        if ($char === '`' && preg_match('/`/', $match[3]) === 1) {
            return null;
        }

        $info = trim($match[3]);
        $word = preg_match('/^(\S+)/', $info, $first) === 1 ? $first[1] : '';

        return ['char' => $char, 'length' => strlen($match[2]), 'indent' => strlen($match[1]), 'php' => $word === 'php', 'started' => false];
    }

    /**
     * A closing fence: up to three spaces, at least as many of the opening's character, nothing after but spaces.
     *
     * @param array{char: string, length: int, indent: int, php: bool, started: bool} $fence
     */
    private static function closes(string $line, array $fence): bool
    {
        $indent = strspn($line, ' ');

        if ($indent > 3) {
            return false;
        }

        $rest = substr($line, $indent);
        $run  = strspn($rest, $fence['char']);

        return $run >= $fence['length'] && trim(substr($rest, $run)) === '';
    }

    /** A code line with as much of its indent removed as the fence's opening had (CommonMark). */
    private static function unindented(string $line, int $indent): string
    {
        return substr($line, min($indent, strspn($line, ' ')));
    }

    private static function withoutReturn(string $line): string
    {
        return str_ends_with($line, "\r") ? substr($line, 0, -1) : $line;
    }

    /** `__DIR__` and `__FILE__` as the Markdown's, so a path beside the `.md` resolves as from a `.pest.php` there. */
    private static function withMarkdownPlace(string $php, string $file): string
    {
        $out = '';

        foreach (PhpToken::tokenize($php) as $token) {
            $out .= match ($token->id) {
                T_DIR   => var_export(dirname($file), true),
                T_FILE  => var_export($file, true),
                default => $token->text,
            };
        }

        return $out;
    }
}
