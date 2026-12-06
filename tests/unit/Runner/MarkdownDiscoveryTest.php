<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Tests\Runner;

use LucianoPereira\Crucible\Attributes\CoversClass;
use LucianoPereira\Crucible\Configuration\Crucible;
use LucianoPereira\Crucible\Exceptions\ConfigurationException;
use LucianoPereira\Crucible\Filesystem\WorkingDirectory;
use LucianoPereira\Crucible\Framework\TestCase;
use LucianoPereira\Crucible\Runner\TestDiscoverer;

/**
 * D-211/D-212: a document's `js` fences are the JavaScript suite's; without one they would never
 * run and the page would read green, so discovery refuses them by name. A `ts` fence is refused
 * even with a suite configured, because the runner compiles `js`.
 */
#[CoversClass(TestDiscoverer::class)]
final class MarkdownDiscoveryTest extends TestCase
{
    use MarkdownProject;

    public function testAPhpOnlyDocumentNeedsNoJavaScriptSuite(): void
    {
        $this->withProject([
            'tests/Cart.crucible.md' => "# Cart\n\n```php\ntest('a', function () { expect(true)->toBeTrue(); });\n```\n",
        ], function (string $root): void {
            $groups = $this->discover($root);

            self::assertCount(1, $groups);
            self::assertCount(1, $groups[0]->tests);
        });
    }

    public function testADocumentOfOnlyJavaScriptIsNotAPhpGroupWhenASuiteIsConfigured(): void
    {
        $cases = [
            'js' => "# JS\n\n```js\nit('a', () => {});\n```\n",
            'ts' => "# Typed\n\n```ts\nit('a', () => {});\n```\n",
        ];

        foreach ($cases as $label => $markdown) {
            $this->withProject(['tests/Doc.crucible.md' => $markdown], function (string $root) use ($label): void {
                self::assertSame([], $this->discover($root, javascript: true), $label);
            });
        }
    }

    /**
     * @return array<string, array{string, string, bool, string, string}>
     */
    private function refusals(): array
    {
        return [
            'js, no suite' => [
                'tests/Mixed.crucible.md',
                "# Mixed\n\n```js\nit('a', () => {});\n```\n",
                false,
                '.',
                'no JavaScript suite is configured',
            ],
            'ts, no suite' => [
                'tests/Typed.crucible.md',
                "# Typed\n\n```ts\nit('a', () => {});\n```\n",
                false,
                '.',
                'no JavaScript suite is configured',
            ],
            'jsx, no suite' => [
                'tests/View.crucible.md',
                "# View\n\n```jsx\nit('a', () => {});\n```\n",
                false,
                '.',
                'no JavaScript suite is configured',
            ],
            'js outside the suite root' => [
                'tests/Mixed.crucible.md',
                "# Mixed\n\n```js\nit('a', () => {});\n```\n",
                true,
                'resources/js',
                'no configured JavaScript suite covers it',
            ],
            'dependency on a shared name' => [
                'tests/Doc.crucible.md',
                "# Doc\n\n## One\n\n```php\ntest('same', function (): void {});\n```\n\n## Two\n\n```php\ntest('same', function (): void {})->depends('same');\n```\n",
                false,
                '.',
                'more than one test named "same"',
            ],
            'dependency on another test file' => [
                'tests/Doc.crucible.md',
                "# Doc\n\n## One\n\n```php\ntest('one', function (): void {});\n```\n\n## Two\n\n```php\ntest('two', function (): void {})->depends('one');\n```\n",
                false,
                '.',
                'another test file of the document',
            ],
        ];
    }

    public function testDiscoveryRefusesUnrunnableJavaScriptAndAmbiguousDependencies(): void
    {
        foreach ($this->refusals() as $label => [$file, $markdown, $javascript, $directory, $message]) {
            $this->withProject([$file => $markdown], function (string $root) use ($label, $javascript, $directory, $message): void {
                $error = $this->refusal(fn(): array => $this->discover($root, $javascript, $directory));

                self::assertStringContainsString($message, $error->getMessage(), $label);
            });
        }
    }

    /**
     * @return list<\LucianoPereira\Crucible\Test\TestGroup>
     */
    private function discover(string $root, bool $javascript = false, string $directory = '.'): array
    {
        $builder = Crucible::configure()->testSuite('Unit', ['tests']);

        if ($javascript) {
            if ($directory === '') {
                throw new ConfigurationException('A JavaScript suite directory cannot be empty.');
            }

            $builder->javascript(directory: $directory, binary: 'scripts/vc-test');
        }

        return (new TestDiscoverer())->discover($builder->build(), new WorkingDirectory($root));
    }

    /**
     * @param callable(): list<\LucianoPereira\Crucible\Test\TestGroup> $discover
     */
    private function refusal(callable $discover): ConfigurationException
    {
        try {
            $discover();
        } catch (ConfigurationException $error) {
            return $error;
        }

        self::fail('discovery did not refuse');
    }
}
