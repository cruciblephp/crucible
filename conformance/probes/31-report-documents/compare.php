<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

/*
 * Runs both engines over the fixture, once per document, and compares
 * the documents line by line against what probe.php records.
 */

require __DIR__ . '/probe.php';
require __DIR__ . '/../20-cli-surface/probe.php';
require __DIR__ . '/../../drift.php';

$root    = \dirname(__DIR__, 3);
$oracles = require $root . '/conformance/oracles-registry.php';

if (!\file_exists($root . '/' . $oracles['phpunit-main']['probe'])) {
    echo "SKIPPED   the phpunit oracle is not installed: ", $oracles['phpunit-main']['install'], "\n";

    exit(0);
}

if (!\str_contains((string) \ini_get('xdebug.mode'), 'coverage')) {
    echo "SKIPPED   xdebug is not in coverage mode — run with -d xdebug.mode=coverage\n";

    exit(0);
}

/**
 * One line per element, in document order: its path, its attributes
 * sorted by name, and its own text.
 *
 * @return list<string>
 */
function lines(string $file, string $fixture): array
{
    if (!\is_file($file)) {
        return [];
    }

    $document                     = new \DOMDocument();
    $document->preserveWhiteSpace = false;

    if (!$document->load($file)) {
        return [];
    }

    $lines = [];
    $walk  = static function (\DOMElement $element, string $path) use (&$walk, &$lines, $fixture): void {
        // Each step names its element, so a row in one file is never
        // taken for the same row in another: by its name, by its line
        // number, or by its place among siblings of its kind.
        $step = $element->nodeName;

        if ($element->hasAttribute('name')) {
            $step .= '[' . \str_replace($fixture, 'FIXTURE', $element->getAttribute('name')) . ']';
        } elseif ($element->hasAttribute('num')) {
            $step .= '[' . $element->getAttribute('num') . ']';
        } elseif ($element->parentNode instanceof \DOMElement) {
            $place = 0;
            $kind  = 0;

            foreach ($element->parentNode->childNodes as $sibling) {
                if ($sibling instanceof \DOMElement && $sibling->nodeName === $element->nodeName) {
                    $kind++;

                    if ($sibling->isSameNode($element)) {
                        $place = $kind;
                    }
                }
            }

            $step .= $kind > 1 ? '[' . $place . ']' : '';
        }

        $here       = $path === '' ? $step : $path . '/' . $step;
        $attributes = [];

        foreach ($element->attributes ?? [] as $attribute) {
            $attributes[$attribute->nodeName] = \in_array($attribute->nodeName, ['generated', 'timestamp'], true)
                ? 'T'
                : \str_replace($fixture, 'FIXTURE', $attribute->nodeValue ?? '');
        }

        \ksort($attributes);

        $text = '';

        foreach ($element->childNodes as $child) {
            if ($child instanceof \DOMText) {
                $text .= \trim($child->nodeValue ?? '');
            }
        }

        if ($element->nodeName === 'timestamp') {
            $text = 'T';
        }

        $line = $here;

        foreach ($attributes as $name => $value) {
            $line .= \sprintf(' %s="%s"', $name, $value);
        }

        $lines[] = $line . ($text === '' ? '' : ' = ' . \str_replace($fixture, 'FIXTURE', $text));

        foreach ($element->childNodes as $child) {
            if ($child instanceof \DOMElement) {
                $walk($child, $here);
            }
        }
    };

    if ($document->documentElement !== null) {
        $walk($document->documentElement, '');
    }

    return $lines;
}

$fixture = __DIR__ . '/fixture';
$scratch = \sys_get_temp_dir() . '/crucible-report-documents-' . \getmypid();

\mkdir($scratch, 0o777, true);

\file_put_contents($scratch . '/crucible.php', \sprintf(
    "<?php\ndeclare(strict_types=1);\nuse LucianoPereira\\Crucible\\Configuration\\Crucible;\nreturn Crucible::configure()\n    ->bootstrap('%s')\n    ->source(include: ['%s'])\n    ->testSuite('probe', '%s');\n",
    $root . '/src/Compat/phpunit-aliases.php',
    $fixture . '/src',
    $fixture . '/tests',
));

$observed = [];

foreach (DOCUMENTS as $format => $option) {
    $oracleOut = $scratch . '/oracle-' . $format . '.xml';
    $ourOut    = $scratch . '/crucible-' . $format . '.xml';

    \capture(['php', '-d', 'xdebug.mode=coverage', $root . '/conformance/phpunit-oracle.php', '--coverage-filter', $fixture . '/src', $option, $oracleOut, $fixture . '/tests'], $scratch);
    \capture(['php', '-d', 'xdebug.mode=coverage', $root . '/crucible', '--configuration', $scratch . '/crucible.php', $option, $ourOut], $scratch);

    $oracle   = \lines($oracleOut, $fixture);
    $crucible = \lines($ourOut, $fixture);

    if ($oracle === [] || $crucible === []) {
        \fwrite(STDERR, \sprintf("%s: one of the documents was not produced — the probe proved nothing.\n", $format));

        exit(2);
    }

    $oracleOnly   = \array_values(\array_diff($oracle, $crucible));
    $crucibleOnly = \array_values(\array_diff($crucible, $oracle));

    // The same lines in another order are a different document: a
    // reader taking a method's row as the start of its lines reads the
    // wrong ones. Asked of the lines both write, so a difference in
    // value cannot hide one in order.
    $ordered = \array_values(\array_intersect($oracle, $crucible)) === \array_values(\array_intersect($crucible, $oracle));

    \printf("%-11s %d of the oracle's %d lines%s\n", $format, \count($oracle) - \count($oracleOnly), \count($oracle), $ordered ? '' : ', in another order');

    foreach ($oracleOnly as $line) {
        $observed[] = $format . ' > ' . $line;
    }

    foreach ($crucibleOnly as $line) {
        $observed[] = $format . ' < ' . $line;
    }

    if (!$ordered) {
        $observed[] = $format . ' order';
    }
}

// The run's own cache lands beside the documents, folders and all.
$remove = static function (string $path) use (&$remove): void {
    if (\is_dir($path) && !\is_link($path)) {
        foreach (\scandir($path) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                $remove($path . '/' . $entry);
            }
        }

        \rmdir($path);

        return;
    }

    \unlink($path);
};

$remove($scratch);

echo "\n";

$drift = \Drift::between(\array_values(\array_unique($observed)), RECORDED);

echo $drift->report('lines (> the oracle only, < Crucible only)', 'a line nobody explained'), "\n";

exit($drift->clean() ? 0 : 1);
