# MarkdownScope

A suite scope written in Markdown (D-210): a directory's `crucible.md`, its `php` blocks the code a
`Pest.php` there would hold, scopes the test files beneath it as that `Pest.php` would.

```php
declare(strict_types=1);

use LucianoPereira\Crucible\Attributes\Group;
use LucianoPereira\Crucible\Configuration\Configuration;
use LucianoPereira\Crucible\Configuration\Php;
use LucianoPereira\Crucible\Configuration\Source;
use LucianoPereira\Crucible\Configuration\TestSuite;
use LucianoPereira\Crucible\Exceptions\ConfigurationException;
use LucianoPereira\Crucible\Filesystem\WorkingDirectory;
use LucianoPereira\Crucible\Impact\SuiteConfiguration;
use LucianoPereira\Crucible\Runner\TestDiscoverer;
use LucianoPereira\Crucible\Test\MarkdownSource;

/**
 * Each discovered test's file and the groups it carries.
 *
 * @return array<string, list<string>>
 */
function groupsUnder(string $fixture): array
{
    $root          = dirname(__DIR__, 3);
    $configuration = new Configuration([new TestSuite('main', ['tests/_fixtures/dialect-detection/' . $fixture])], new Source(), new Php());
    $groups        = [];

    foreach ((new TestDiscoverer())->discover($configuration, new WorkingDirectory($root)) as $group) {
        foreach ($group->tests as $test) {
            $groups[basename($test->id->file)] = array_map(static fn(Group $g): string => $g->name, $test->metadata->ofType(Group::class));
        }
    }

    ksort($groups);

    return $groups;
}
```

The scope applies where its `in()` says, and nowhere else; the scope itself is no test file.

```php
it('scopes the test files under it as a Pest.php would, and is not a test file itself', function (): void {
    expect(groupsUnder('markdown-scope'))->toBe(['Outside.crucible.md' => [], 'Scoped.crucible.md' => ['scoped']]);
});
```

A directory has one scope. With a `Pest.php` and a `crucible.md` side by side, the order they would
apply in is one nobody chose, so the pair is refused by name.

```php
it('refuses a directory holding both a Pest.php and a crucible.md', function (): void {
    expect(fn () => MarkdownSource::scopeIn(dirname(__DIR__, 2) . '/_fixtures/dialect-detection/markdown-scope-both'))
        ->toThrow(ConfigurationException::class, 'has both a Pest.php and a crucible.md');
});
```

Impact selection sees it as it sees a `Pest.php`: the scope is configuration above the files it
scopes, so a change to it selects them.

```php
it('lists a crucible.md as configuration above the files beneath it', function (): void {
    $root     = dirname(__DIR__, 3);
    $fixtures = $root . DIRECTORY_SEPARATOR . 'tests' . DIRECTORY_SEPARATOR . '_fixtures' . DIRECTORY_SEPARATOR . 'dialect-detection' . DIRECTORY_SEPARATOR . 'markdown-scope';
    $file     = $fixtures . DIRECTORY_SEPARATOR . 'Inner' . DIRECTORY_SEPARATOR . 'Scoped.crucible.md';

    expect(SuiteConfiguration::above($root, $file))->toContain($fixtures . DIRECTORY_SEPARATOR . 'crucible.md');
});
```
