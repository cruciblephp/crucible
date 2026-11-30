<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

/*
 * B8: the visit() grammar in the pest dialect — the spec's own
 * example shape (spec/pest-api.md §6), fluent chain and all.
 */

// The root crucible.php gives visit(): CRUCIBLE_PLAYWRIGHT_ROOT when set (ORACLES.md), the oracle install otherwise.
function browserOracleReady(): bool
{
    $env  = \getenv('CRUCIBLE_PLAYWRIGHT_ROOT');
    $root = \is_string($env) && $env !== '' ? $env : \dirname(__DIR__, 3) . '/browser-oracle';

    return \is_file($root . '/node_modules/.bin/playwright');
}

\it('may visit a page and chain assertions', function (): void {
    $page = \visit('data:text/html,' . \rawurlencode('<title>Dialect</title><h1>Welcome</h1><button onclick="document.title=\'Pressed\'">Go</button>'));

    $page->assertSee('Welcome')
        ->assertTitle('Dialect')
        ->press('Go')
        ->assertTitle('Pressed');
})->skip(fn(): bool => !\browserOracleReady(), 'No Playwright install available.');

\it('refuses relative urls until a server bridge exists', function (): void {
    \expect(fn(): mixed => \visit('/dashboard'))
        ->toThrow(LucianoPereira\Crucible\Browser\BrowserNotEnabledException::class, 'relative URLs');
})->skip(fn(): bool => !\browserOracleReady(), 'No Playwright install available.');
