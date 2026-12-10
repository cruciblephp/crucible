# Method shape

What the coverage documents say about a method: its line range, the lines that are its own
statements, its signature, whether it counts as covered, and how its numbers print. Every value
below was measured against PHPUnit 13.4.7's Clover, OpenClover, Crap4J and coverage XML over the
fixture of conformance probe 31 before it was written here.

```php
declare(strict_types=1);

use LucianoPereira\Crucible\Coverage\CloverWriter;
use LucianoPereira\Crucible\Coverage\CoverageData;
use LucianoPereira\Crucible\Coverage\ReportNumber;
use LucianoPereira\Crucible\Coverage\SourceAnalysis;
use LucianoPereira\Crucible\Coverage\SourceMethod;

function method(string $body, string $name): SourceMethod
{
    $analysis = SourceAnalysis::parse("<?php\nnamespace N;\nclass C\n{\n" . $body . "}\n");

    return $analysis->classes['N\\C']->methods[$name];
}
```

A method that returns by reference is a method like any other. It was left out of every report,
because the name after `function` was looked for and `&` stood in the way.

```php
it('lists a method that returns by reference, and prints the ampersand', function (): void {
    $method = method("    public function &all(): array\n    {\n        return \$this->all;\n    }\n", 'all');

    expect($method->signature())->toBe('&all(): array');
    expect([$method->startLine, $method->endLine])->toBe([5, 8]);
});
```

A method may take any keyword for its name, and the tokenizer hands `list`, `empty`, `match`, `fn`
and `do` over as keywords. Each was left out, and declaring `match` opened a match block, so the
method's own `=>` counted as arms.

```php
it('lists a method named with a keyword, and opens nothing by declaring it', function (): void {
    $source = "    public static function list(): array\n    {\n        return [];\n    }\n\n"
        . "    public function match(array \$x): int\n    {\n        foreach (\$x as \$k => \$v) {\n        }\n        return 1;\n    }\n\n"
        . "    public function do(): void\n    {\n        while (false) {\n        }\n    }\n";

    expect(method($source, 'list')->signature())->toBe('list(): array');
    expect(method($source, 'match')->complexity)->toBe(2);
    expect(method($source, 'do')->complexity)->toBe(2);
    expect(array_keys(SourceAnalysis::parse("<?php\n\$o = new class extends ArrayObject {};\n")->classes))->toBe([]);
});
```

A signature is each parameter's type and name and the return type. A default, a promoted
property's modifiers, an attribute, `&` and `...` are not part of it. A type prints as written with
its spaces gone, except that a single class name, nullable or not, loses its leading backslash.

```php
it('prints a signature as the incumbent does', function (): void {
    $method = method(
        "    public function __construct(\n"
        . "        #[\\SensitiveParameter] private readonly \\DateTimeInterface \$at,\n"
        . "        ?\\Countable \$maybe = null,\n"
        . "        int | null \$spaced = 1,\n"
        . "        (\\Countable&\\Traversable)|null \$dnf = null,\n"
        . "        array \$list = [1, 2],\n"
        . "        int &...\$rest,\n"
        . "    ) {\n    }\n",
        '__construct',
    );

    expect($method->signature())->toBe(
        '__construct(DateTimeInterface $at, ?Countable $maybe, int|null $spaced, (\Countable&\Traversable)|null $dnf, array $list, int $rest)',
    );
    expect($method->parameters)->toStartWith('DateTimeInterface $at, ');
    expect(method("    public static function make(): ?\\N\\C\n    {\n    }\n", 'make')->signature())
        ->toBe('make(): ?N\C');
});
```

A method ends on its closing brace. A body written on the declaration line ends there; stretching
it to the next line holding only a brace took the next method's brace, and the coverage map then
dropped that brace as redundant, so the empty method after a one-liner read as never run.

```php
it('ends each method on its own closing brace', function (): void {
    $source = "    public function one(): int { return 1; }\n\n    private function empty(): void\n    {\n    }\n";

    expect([method($source, 'one')->startLine, method($source, 'one')->endLine])->toBe([5, 5]);
    expect([method($source, 'empty')->startLine, method($source, 'empty')->endLine])->toBe([7, 9]);
});
```

The statements of a method start at its body. Xdebug reports a promoted parameter's line as
executed; it is part of the signature, and no statement. A body on the declaration line starts
there, so a one-line method has its one statement.

```php
it('counts a method from its body, not its signature', function (): void {
    $promoted = method("    public function __construct(\n        public int \$a,\n    ) {\n        \$this->a++;\n    }\n", '__construct');

    expect($promoted->firstBodyLine())->toBe(7);
    expect($promoted->counts([6 => 1, 8 => 1, 9 => 1]))->toBe(['executable' => 2, 'executed' => 2]);
    expect(method("    public function one(): int { return 1; }\n", 'one')->counts([5 => 1]))
        ->toBe(['executable' => 1, 'executed' => 1]);
});
```

A method is covered when all of it ran. Counting any method that ran at all made a half-run method
covered, and Clover's `coveredmethods` larger than the incumbent's.

```php
it('counts a method covered only when every line of it ran', function (): void {
    $method = method("    public function m(\$a)\n    {\n        if (\$a) {\n            return 1;\n        }\n        return 2;\n    }\n", 'm');

    expect($method->fullyCovered([7 => 1, 8 => 1, 10 => 1]))->toBeTrue();
    expect($method->fullyCovered([7 => 1, 8 => 1, 10 => 0]))->toBeFalse();
    expect($method->fullyCovered([]))->toBeFalse();
});
```

A CRAP index or a coverage percentage prints with at most two decimals and nothing trailing, and an
exact half goes to the even digit, as sprintf rounds it: round() first made 4.125 print 4.13.

```php
it('prints a report number as the incumbent does', function (): void {
    expect(array_map(ReportNumber::format(...), [1.0, 50.0, 37.5, 4.125, 2.256, 0.0, 100.0]))
        ->toBe(['1', '50', '37.5', '4.12', '2.26', '0', '100']);
});
```

Clover rows come in line order, the method's own row first where it shares a line with a statement,
and each OpenClover package carries its own totals, not the project's.

```php
it('orders Clover rows by line and totals each OpenClover package on its own', function (): void {
    $directory = sys_get_temp_dir() . '/crucible-method-shape-' . getmypid();
    mkdir($directory);
    file_put_contents($directory . '/A.php', "<?php\nnamespace A;\nclass One\n{\n    public function one(): int\n    {\n        return 1;\n    }\n}\n");
    file_put_contents($directory . '/B.php', "<?php\nnamespace B;\nclass Two\n{\n    public function two(): int { return 2; }\n\n    public function three(): int\n    {\n        return 3;\n    }\n}\n");

    $data   = new CoverageData([$directory . '/A.php' => [7 => 1], $directory . '/B.php' => [5 => 1, 9 => 0]]);
    $clover = (new CloverWriter())->write($data, 0);
    $open   = (new CloverWriter(openClover: true))->write($data, 0);

    unlink($directory . '/A.php');
    unlink($directory . '/B.php');
    rmdir($directory);

    expect($clover)->toContain(
        "<line num=\"5\" type=\"method\" name=\"two\" visibility=\"public\" complexity=\"1\" crap=\"1\" count=\"1\"/>\n"
        . "        <line num=\"7\" type=\"method\" name=\"three\" visibility=\"public\" complexity=\"1\" crap=\"2\" count=\"0\"/>\n"
        . "        <line num=\"9\" type=\"stmt\" count=\"0\"/>\n",
    );
    expect($clover)->toContain('statements="2" coveredstatements="1"');
    expect($open)->toContain("<package name=\"A\">\n      <metrics complexity=\"1\" elements=\"2\" coveredelements=\"2\"");
    expect($open)->toContain("<package name=\"B\">\n      <metrics complexity=\"2\" elements=\"4\" coveredelements=\"2\"");
});
```
