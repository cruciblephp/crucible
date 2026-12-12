<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

/*
 * Observed types
 *
 * `--observe-types` rewrites each loaded file with probes and reports a docblock a call contradicts.
 * Three things went wrong on the panel. A lone bracket inside a string broke the rewrite, so every
 * test loading that file failed (D-224). And two docblocks that hold were reported: a template
 * inherited from an interface was read as a class, and a quoted literal holding a dot had the
 * namespace spliced into it (D-225).
 */

use LucianoPereira\Crucible\Filesystem\WorkingDirectory;
use LucianoPereira\Crucible\Tests\Types\Observed\Fixtures\Shelf;
use LucianoPereira\Crucible\Types\Observed\IncludeRewriter;
use LucianoPereira\Crucible\Types\Observed\NameContext;
use LucianoPereira\Crucible\Types\Observed\ObservedRun;
use LucianoPereira\Crucible\Types\Observed\Observer;
use LucianoPereira\Crucible\Types\Observed\ProbeRewriter;

const SHELF = __DIR__ . '/Fixtures/Shelf.php';

/** Shelf, loaded once through the rewriter, and the observer emptied. */
function observedShelf(): Shelf
{
    ObservedRun::preload();

    if (!\class_exists(Shelf::class, false)) {
        $rewriter = new ProbeRewriter();

        IncludeRewriter::register(static fn(string $path): ?string => WorkingDirectory::portable($path) === WorkingDirectory::portable(SHELF) ? $rewriter->rewrite((string) \file_get_contents($path)) : null);

        try {
            require SHELF;
        } finally {
            IncludeRewriter::unregister();
        }
    }

    Observer::reset();

    return new Shelf();
}

/** @return array<string, mixed> */
function shelfContradictions(string $method): array
{
    return Observer::functions()[Shelf::class . '::' . $method]->contradictions ?? [];
}

// The rewriter matches a bracket by its token's id. In `" CHECK ({$c})"` the piece of the string after
// the `}` is a token whose text is `)`; matched by text, it closed a bracket nothing had opened, and the
// rewrite ran past the tokens (`Call to a member function is() on null`) or wrote PHP that does not
// parse.

\it('rewrites a string holding a lone bracket into PHP that parses', function (): void {
    $source = "<?php\nfinal class Check\n{\n    public function sql(string \$c): string\n    {\n        return \" CHECK ({\$c})\";\n    }\n\n    public function after(): int\n    {\n        return 1;\n    }\n}\n";

    $rewritten = (new ProbeRewriter())->rewrite($source);

    \expect(fn() => \token_get_all($rewritten, TOKEN_PARSE))->not->toThrow(ParseError::class);
    \expect(\substr_count($rewritten, '::enter('))->toBe(2);
    \expect(\substr_count($rewritten, '::returned('))->toBe(2);
});

// Loaded through the rewriter, the method runs as written.

\it('runs a method returning such a string as written', function (): void {
    \expect(\observedShelf()->check('a > 0'))->toBe(' CHECK (a > 0)');
});

// A template is declared on the class or interface whose docblock the tag sits beside, so the
// inherited `@return TGet` names `Casts`' template and is not checked against a value.

\it('reads a template an inherited tag names as a template', function (): void {
    \expect(\observedShelf()->get())->toBe('tea');
    \expect(\shelfContradictions('get'))->toBe([]);
});

// A quoted literal is a value, left as written; only the names outside quotes are qualified.

\it('leaves a quoted literal as written and qualifies the names beside it', function (): void {
    \expect(\observedShelf()->section('wiki.sections'))->toBe('wiki.sections');
    \expect(\shelfContradictions('section'))->toBe([]);

    $names = NameContext::ofSource("<?php\nnamespace App\\Wiki;\nuse Foo\\Bar;\n");

    \expect($names->resolve("'wiki.sections'|\"a.b\"|Bar|Baz"))->toBe("'wiki.sections'|\"a.b\"|\\Foo\\Bar|\\App\\Wiki\\Baz");
    \expect($names->resolve("'it\\'s.here'|Baz"))->toBe("'it\\'s.here'|\\App\\Wiki\\Baz");
});

// A literal that does not hold is still reported.

\it('still reports a literal the value does not match', function (): void {
    \expect(\observedShelf()->section('wiki.other'))->toBe('wiki.other'); // @phpstan-ignore argument.type (the call the docblock forbids is the point)

    \expect(\array_keys(\shelfContradictions('section')))->toBe(['$key']);
});
