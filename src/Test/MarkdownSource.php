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
use function count;
use function dirname;
use function explode;
use function file_get_contents;
use function file_put_contents;
use function filemtime;
use function glob;
use function hash;
use function hash_file;
use function implode;
use function in_array;
use function is_dir;
use function is_file;
use function min;
use function mkdir;
use function preg_match;
use function preg_replace;
use function rename;
use function rtrim;
use function sprintf;
use function str_ends_with;
use function str_replace;
use function str_starts_with;
use function strlen;
use function strspn;
use function strtolower;
use function substr;
use function sys_get_temp_dir;
use function time;
use function trim;
use function uniqid;
use function unlink;
use function var_export;

use const DIRECTORY_SEPARATOR;
use const T_DIR;
use const T_FILE;

/**
 * A crucible-dialect test file written in Markdown (D-208), or a directory's suite scope
 * written in Markdown (D-210), compiled to the PHP the dialect loads: its `php` blocks, in
 * order, as one file, every other line blank so each code line keeps its number in the
 * Markdown, and `__DIR__` and `__FILE__` the Markdown's own.
 *
 * A test document may hold several test files (D-211): a heading node with its own code is one,
 * and an `@file` marker inside a heading opens another. {@see cells()} finds them, and
 * {@see compiledCell()} compiles one the same way, so each keeps its own `uses()`, hooks,
 * prologue and line numbers.
 */
final class MarkdownSource
{
    /** The suffix that names the crucible dialect in Markdown, as `.crucible.php` names it in PHP. */
    public const string SUFFIX = '.crucible.md';

    /** The temp directory that holds compiled Markdown, shared by every worker of a run. */
    public const string CACHE = 'crucible-markdown';

    /** How long a compiled file stays before the next first compile removes it. */
    private const int CACHE_TTL = 86400;

    private static bool $pruned = false;

    /** Whether `$file` names a Markdown test file. */
    public static function isMarkdown(string $file): bool
    {
        return str_ends_with($file, self::SUFFIX);
    }

    /** Whether `$file` is a file this class compiled, not a source file (D-211). */
    public static function isCompiled(string $file): bool
    {
        $normalized = str_replace('\\', '/', $file);
        $prefix     = rtrim(str_replace('\\', '/', sys_get_temp_dir()), '/') . '/' . self::CACHE . '/';

        return str_starts_with($normalized, $prefix) && str_ends_with($normalized, '.php');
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
        $markdown = self::contents($file);

        // The compiler is part of the key: a fixed compile must never reuse what an older one wrote.
        return self::cache(self::compile($markdown, $file), self::compiler() . "\0" . $file . "\0" . $markdown, $file);
    }

    /** A source's contents, or a configuration error naming it. */
    private static function contents(string $file): string
    {
        $markdown = file_get_contents($file);

        if ($markdown === false) {
            throw new ConfigurationException(sprintf('%s could not be read.', $file));
        }

        return $markdown;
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
     * @return array{char: string, length: int, indent: int, language: string, php: bool, started: bool}|null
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

        $info     = trim($match[3]);
        $word     = preg_match('/^(\S+)/', $info, $first) === 1 ? strtolower($first[1]) : '';
        $language = $word;

        return ['char' => $char, 'length' => strlen($match[2]), 'indent' => strlen($match[1]), 'language' => $language, 'php' => $language === 'php', 'started' => false];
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

    /**
     * The test files a Markdown document holds (D-211): a heading node with its own code is one,
     * and an `@file` marker inside a heading opens another. A node with no code is documentation,
     * and a document with no code yields none. Anchors are `[a-z0-9-]+`, unique, from the `@file`
     * name, else the heading, else `top`; the ordinal follows a repeat.
     *
     * @param non-empty-string $file absolute path of the `.md`
     *
     * @return list<MarkdownCell>
     */
    public static function cells(string $file): array
    {
        $markdown = self::contents($file);

        return self::cellsOf($markdown);
    }

    /**
     * The distinct language words a document's fences carry, in document order: `php` (this
     * compiler's), `js` (the JavaScript suite's), and any other word — so a `ts` fence can be
     * refused by name instead of silently read as documentation (D-211). Only a fence's opening
     * line is read, so the same word inside a block is the code's.
     *
     * @param non-empty-string $file absolute path of the `.md`
     *
     * @return list<string>
     */
    public static function fenceLanguages(string $file): array
    {
        $markdown = self::contents($file);

        $fence = null;
        $found = [];

        foreach (explode("\n", $markdown) as $raw) {
            $line = self::withoutReturn($raw);

            if ($fence === null) {
                $fence = self::opening($line);

                if ($fence !== null && $fence['language'] !== '' && !in_array($fence['language'], $found, true)) {
                    $found[] = $fence['language'];
                }

                continue;
            }

            if (self::closes($line, $fence)) {
                $fence = null;
            }
        }

        return $found;
    }

    /**
     * {@see cells()} over Markdown already read. Kept separate so a caller may parse once.
     *
     * @return list<MarkdownCell>
     */
    public static function cellsOf(string $markdown): array
    {
        $lines   = explode("\n", $markdown);
        $cells   = [];
        $current = null;
        $heading = '';
        $fence   = null;

        foreach ($lines as $index => $raw) {
            $line = self::withoutReturn($raw);

            if ($fence !== null) {
                if (!self::closes($line, $fence)) {
                    $fence['lines'][] = self::unindented($line, $fence['indent']);

                    continue;
                }

                $current = self::close($cells, $current, $heading, $fence, $index);
                $fence   = null;

                continue;
            }

            $open = self::opening($line);

            if ($open !== null) {
                $fence = $open + ['start' => $index + 1, 'lines' => []];

                continue;
            }

            if (preg_match('/^ {0,3}#{1,6}[ \t]+(.*)$/', $line, $match) === 1) {
                $current = self::flush($cells, $current);
                $heading = trim($match[1]);
            }
        }

        // An unclosed fence runs to the last line: the compiler has always kept it as code.
        if ($fence !== null) {
            $current = self::close($cells, $current, $heading, $fence, count($lines));
        }

        self::flush($cells, $current);

        return self::anchored($cells);
    }

    /**
     * The PHP for one test file of a document: the same compile as {@see compile()}, over only
     * that test file's fences, so every line still keeps its Markdown number.
     */
    public static function compileCell(string $markdown, string $file, MarkdownCell $cell): string
    {
        $lines = explode("\n", $markdown);
        $out   = [];

        foreach ($lines as $index => $unused) {
            $out[$index] = '';
        }

        foreach ($cell->fences as $fence) {
            $started = false;

            for ($i = $fence['start']; $i <= $fence['end'] && $i < count($lines); $i++) {
                $code  = self::unindented(self::withoutReturn($lines[$i]), $fence['indent']);
                $opens = !$started && trim($code) === '<?php';

                if (trim($code) !== '') {
                    $started = true;
                }

                $out[$i] = $opens ? '' : $code;
            }
        }

        $out[0] = '<?php';

        return self::withMarkdownPlace(implode("\n", $out), $file);
    }

    /**
     * The compiled file for one test file of a document, in the same temp directory as
     * {@see compiled()} and named by the compiler, the path, the anchor and the PHP it wrote, so
     * two test files of one document never share a file (a second `require` of one path would
     * redeclare its functions) and an edit makes a new one.
     *
     * @param non-empty-string $file absolute path of the `.md`
     *
     * @return non-empty-string
     */
    public static function compiledCell(string $file, MarkdownCell $cell): string
    {
        $markdown = self::contents($file);

        $php = self::compileCell($markdown, $file, $cell);

        return self::store($php, $cell->anchor . "\0" . $php, $file);
    }

    /**
     * Writes `$php` under a key and returns the path, reusing a file that is already whole.
     *
     * @param non-empty-string $key  what makes this compile distinct
     * @param non-empty-string $file the `.md`, for messages
     *
     * @return non-empty-string
     */
    private static function store(string $php, string $key, string $file): string
    {
        return self::cache($php, self::compiler() . "\0" . $file . "\0" . $key, $file);
    }

    /**
     * Writes `$php` into the fixed cache under `$key` and returns the path. Written beside and
     * renamed, so two workers compiling at once never see half a file.
     *
     * @param non-empty-string $key
     * @param non-empty-string $file the `.md`, for messages
     *
     * @return non-empty-string
     */
    private static function cache(string $php, string $key, string $file): string
    {
        if (!self::$pruned) {
            self::$pruned = true;
            self::prune();
        }

        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . self::CACHE;
        $target    = $directory . DIRECTORY_SEPARATOR . hash('xxh128', $key) . '.php';

        if (is_file($target)) {
            return $target;
        }

        if (!is_dir($directory) && !@mkdir($directory, 0o777, true) && !is_dir($directory)) {
            throw new ConfigurationException(sprintf('%s could not be created for %s.', $directory, $file));
        }

        $partial = $target . '.' . uniqid('', true);

        if (file_put_contents($partial, $php) === false || !@rename($partial, $target)) {
            throw new ConfigurationException(sprintf('%s could not be compiled into %s.', $file, $directory));
        }

        return $target;
    }

    /**
     * Removes compiled files older than `$seconds`; called once per process by {@see cache()}.
     * A file another worker is writing is never a `.php` yet, so a partial is left alone.
     */
    public static function prune(int $seconds = self::CACHE_TTL): void
    {
        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . self::CACHE;
        $files     = glob($directory . DIRECTORY_SEPARATOR . '*.php');

        if ($files === false) {
            return;
        }

        $cutoff = time() - $seconds;

        foreach ($files as $file) {
            $modified = @filemtime($file);

            if ($modified !== false && $modified < $cutoff) {
                @unlink($file);
            }
        }
    }

    /**
     * A document's test files, anchored and deduplicated. A marker is slugged from its name, a
     * heading node from its heading, the root from `top`; a repeat gets `-2`, `-3`.
     *
     * @param list<array{heading: string, anchor: ?string, language: ?non-empty-string, fences: list<array{start: int, end: int, indent: int}>}> $cells
     *
     * @return list<MarkdownCell>
     */
    private static function anchored(array $cells): array
    {
        $seen = [];
        $out  = [];

        foreach ($cells as $cell) {
            $base    = self::slug($cell['anchor'] ?? $cell['heading']);
            $base    = $base === '' ? 'top' : $base;
            $anchor  = $base;
            $ordinal = 2;

            if ($cell['language'] === null) {
                continue;
            }

            while (isset($seen[$anchor])) {
                $anchor = $base . '-' . $ordinal++;
            }

            $seen[$anchor] = true;
            $out[]         = new MarkdownCell($anchor, $cell['heading'], $cell['language'], $cell['fences']);
        }

        return $out;
    }

    /**
     * @return array{heading: string, anchor: ?string, language: ?non-empty-string, fences: list<array{start: int, end: int, indent: int}>}
     */
    private static function node(string $heading, ?string $anchor): array
    {
        return ['heading' => $heading, 'anchor' => $anchor, 'language' => null, 'fences' => []];
    }

    /**
     * @param list<array{heading: string, anchor: ?string, language: ?non-empty-string, fences: list<array{start: int, end: int, indent: int}>}> $cells
     * @param ?array{heading: string, anchor: ?string, language: ?non-empty-string, fences: list<array{start: int, end: int, indent: int}>} $current
     */
    private static function flush(array &$cells, ?array $current): null
    {
        if ($current !== null && $current['fences'] !== []) {
            $cells[] = $current;
        }

        return null;
    }

    /**
     * Closes a code fence into the open test file, starting one when the fence carries an
     * `@file` marker or no file is open. A non-code fence closes nothing.
     *
     * @param list<array{heading: string, anchor: ?string, language: ?non-empty-string, fences: list<array{start: int, end: int, indent: int}>}> $cells
     * @param ?array{heading: string, anchor: ?string, language: ?non-empty-string, fences: list<array{start: int, end: int, indent: int}>} $current
     * @param array{char: string, length: int, indent: int, language: string, start: int, lines: list<string>} $fence
     *
     * @return ?array{heading: string, anchor: ?string, language: ?non-empty-string, fences: list<array{start: int, end: int, indent: int}>}
     */
    private static function close(array &$cells, ?array $current, string $heading, array $fence, int $closing): ?array
    {
        if (!self::isCode($fence['language'])) {
            return $current;
        }

        $marker = self::markerOf($fence['lines']);

        if ($marker !== null) {
            $current = self::flush($cells, $current);
            $current = self::node($heading, $marker);
        } elseif ($current === null) {
            $current = self::node($heading, null);
        }

        return self::admit($current, $fence, $closing);
    }

    /**
     * Adds a `php` fence's lines to the test file. The `js` fences of the same document are the
     * JavaScript frontend's (D-211) and are not this compiler's code, so they stay blank here.
     *
     * @param array{heading: string, anchor: ?string, language: ?non-empty-string, fences: list<array{start: int, end: int, indent: int}>} $current
     * @param array{char: string, length: int, indent: int, language: string, start: int, lines: list<string>} $fence
     *
     * @return array{heading: string, anchor: ?string, language: ?non-empty-string, fences: list<array{start: int, end: int, indent: int}>}
     */
    private static function admit(array $current, array $fence, int $closing): array
    {
        $current['language'] = 'php';
        $start               = $fence['start'];
        $end                 = $closing - 1;

        if ($end >= $start) {
            $current['fences'][] = ['start' => $start, 'end' => $end, 'indent' => $fence['indent']];
        }

        return $current;
    }

    /** Whether a fence's first word names the code this compiler owns: `php`, and nothing else. */
    private static function isCode(string $language): bool
    {
        return $language === 'php';
    }

    /**
     * The `@file` name at the top of a fence, or null. Only the first non-blank code line is read,
     * so the same comment further down is the code's own.
     *
     * @param list<string> $codeLines
     */
    private static function markerOf(array $codeLines): ?string
    {
        foreach ($codeLines as $line) {
            $trimmed = trim($line);

            if ($trimmed === '') {
                continue;
            }

            if (preg_match('/^\/\*\*\s*@file\s+(.+?)\s*\*\/$/', $trimmed, $match) === 1) {
                return trim($match[1]) === '' ? null : trim($match[1]);
            }

            return null;
        }

        return null;
    }

    /** An id-safe anchor: lowercase, runs of anything else become one dash. */
    private static function slug(string $text): string
    {
        $slug = preg_replace('/[^a-z0-9]+/', '-', strtolower($text));

        return trim($slug ?? '', '-');
    }
}
