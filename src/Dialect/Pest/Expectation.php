<?php

declare(strict_types=1);
/*
 * This file is part of Crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace LucianoPereira\Crucible\Dialect\Pest;

use ArrayAccess;
use BadMethodCallException;
use Closure;
use InvalidArgumentException;
use LucianoPereira\Crucible\Architecture\Architecture;
use LucianoPereira\Crucible\Architecture\ArchPredicates;
use LucianoPereira\Crucible\Assert\Assert;
use LucianoPereira\Crucible\Assert\AssertionFailedError;
use LucianoPereira\Crucible\Assert\Constraint\ArrayHasKey;
use LucianoPereira\Crucible\Assert\Constraint\Callback;
use LucianoPereira\Crucible\Assert\Constraint\Constraint;
use LucianoPereira\Crucible\Assert\Constraint\DirectoryExists;
use LucianoPereira\Crucible\Assert\Constraint\FileExists;
use LucianoPereira\Crucible\Assert\Constraint\GreaterThan;
use LucianoPereira\Crucible\Assert\Constraint\HasCount;
use LucianoPereira\Crucible\Assert\Constraint\IsEmpty;
use LucianoPereira\Crucible\Assert\Constraint\IsEqual;
use LucianoPereira\Crucible\Assert\Constraint\IsFalse;
use LucianoPereira\Crucible\Assert\Constraint\IsIdentical;
use LucianoPereira\Crucible\Assert\Constraint\IsInfinite;
use LucianoPereira\Crucible\Assert\Constraint\IsInstanceOf;
use LucianoPereira\Crucible\Assert\Constraint\IsJson;
use LucianoPereira\Crucible\Assert\Constraint\IsList;
use LucianoPereira\Crucible\Assert\Constraint\IsNan;
use LucianoPereira\Crucible\Assert\Constraint\IsNull;
use LucianoPereira\Crucible\Assert\Constraint\IsTrue;
use LucianoPereira\Crucible\Assert\Constraint\IsType;
use LucianoPereira\Crucible\Assert\Constraint\LessThan;
use LucianoPereira\Crucible\Assert\Constraint\LogicalNot;
use LucianoPereira\Crucible\Assert\Constraint\LogicalOr;
use LucianoPereira\Crucible\Assert\Constraint\MatchesRegularExpression;
use LucianoPereira\Crucible\Assert\Constraint\MatchesShape;
use LucianoPereira\Crucible\Assert\Constraint\ObjectHasProperty;
use LucianoPereira\Crucible\Assert\Constraint\PathConstraint;
use LucianoPereira\Crucible\Assert\Constraint\StringEndsWith;
use LucianoPereira\Crucible\Assert\Constraint\StringStartsWith;
use LucianoPereira\Crucible\Assert\Constraint\TraversableContains;
use LucianoPereira\Crucible\Assert\Constraint\TraversableContainsOnlyInstancesOf;
use LucianoPereira\Crucible\Assert\Exporter;
use LucianoPereira\Crucible\Assert\PhpUnitExporter;
use LucianoPereira\Crucible\Assert\ValueType;
use LucianoPereira\Crucible\Configuration\Quirk;
use LucianoPereira\Crucible\Snapshot\Snapshots;
use ReflectionClass;
use ReflectionEnum;
use ReflectionFunction;
use ReflectionMethod;
use ReflectionNamedType;
use Stringable;
use Throwable;
use UnitEnum;

use function array_all;
use function array_any;
use function array_first;
use function array_key_exists;
use function array_map;
use function array_values;
use function class_exists;
use function class_implements;
use function class_parents;
use function class_uses;
use function count;
use function ctype_alnum;
use function ctype_alpha;
use function ctype_digit;
use function ctype_lower;
use function ctype_upper;
use function ctype_xdigit;
use function debug_backtrace;
use function enum_exists;
use function explode;
use function filter_var;
use function get_mangled_object_vars;
use function get_object_vars;
use function gettype;
use function implode;
use function in_array;
use function interface_exists;
use function is_array;
use function is_bool;
use function is_countable;
use function is_float;
use function is_int;
use function is_iterable;
use function is_object;
use function is_readable;
use function is_resource;
use function is_string;
use function is_subclass_of;
use function is_writable;
use function iterator_to_array;
use function json_decode;
use function mb_strlen;
use function mb_substr;
use function method_exists;
use function preg_match;
use function preg_replace;
use function property_exists;
use function sprintf;
use function str_contains;
use function str_replace;
use function str_starts_with;
use function strtolower;
use function trait_exists;
use function trigger_error;
use function trim;

use const FILTER_FLAG_HOSTNAME;
use const FILTER_VALIDATE_DOMAIN;
use const FILTER_VALIDATE_EMAIL;
use const FILTER_VALIDATE_IP;
use const FILTER_VALIDATE_MAC;
use const FILTER_VALIDATE_URL;

/**
 * The pest spec's expect() chain, compiled onto Crucible's constraint
 * engine (D-008: every dialect's assertions funnel through the same
 * constraints, so failures look identical everywhere and risky
 * detection counts them for free).
 *
 * `->not` negates exactly the next matcher; `->and($value)` starts a
 * fresh chain on a new value; `->each` fans the following matchers
 * out over every item of an iterable value. Property access that is
 * not a modifier is a higher-order expectation: `expect($user)->name`
 * is `expect($user->name)`.
 *
 * The value's type rides the chain for the analyser (D-128): see
 * `ExpectationChainReturnTypeExtension`.
 *
 * @template-covariant TValue = mixed
 *
 * @property-read Expectation<TValue> $each
 * @property-read Expectation<TValue> $not
 */
final class Expectation
{
    private const string UUID_PATTERN
        = '/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/D';

    /**
     * 26 characters of Crockford base32 — the alphabet without I, L, O
     * and U. Uppercase only, and no range check on the first character:
     * the spec restricts it to 0-7 while the timestamp fits 48 bits, but
     * the incumbent does not enforce that and neither does this.
     */
    private const string ULID_PATTERN = '/^[0-9ABCDEFGHJKMNPQRSTVWXYZ]{26}$/D';

    /** Case-style vocabulary, shared by the toBe*Case and toHave*CaseKeys families. */
    /**
     * The case conventions exactly as Pest 5.1.1 writes them.
     *
     * They are character classes rather than shapes, so a separator is
     * legal anywhere (`'-a'`, `'a--b'` and `'---'` are all kebab-case),
     * digits are not legal at all, and camelCase/StudlyCase carry
     * length minimums. A stricter reading is defensible and Crucible
     * used to apply one — but D-004 makes the dialect's defaults the
     * incumbent's defaults, and D-008 gives each dialect an external
     * spec to implement rather than improve. The stricter set belongs
     * to the crucible dialect, which is where a surface has to earn its
     * existence beyond the Pest one.
     *
     * @var array<non-empty-string, non-empty-string>
     */
    private const array CASE_PATTERNS = [
        'camelCase'  => '/^\p{Ll}\p{L}+$/uD',
        'kebab-case' => '/^[\p{Ll}\-]+$/uD',
        'snake_case' => '/^[\p{Ll}_]+$/uD',
        'StudlyCase' => '/^\p{Lu}\p{Ll}\p{L}+$/uD',
    ];

    /** @var array<non-empty-string, Closure> */
    private static array $extensions = [];

    /**
     * The incumbent bugs this run was asked to reproduce (`->quirks()`).
     * Empty by default: Crucible answers correctly and records the
     * divergence, because copying a defect down makes it the spec.
     *
     * @var list<Quirk>
     */
    private static array $quirks = [];

    private bool $negated = false;

    /** When true, matchers apply to every item of the iterable value. */
    private bool $spread = false;

    /**
     * Set on a higher-order child (property/key access): the
     * expectation this one's member access started from — a chain
     * always re-derives the next member from there, never from an
     * intermediate leaf. Null on a root expectation.
     */
    private ?self $root = null;

    /**
     * True once a matcher has run since the last member access: the
     * next ->member reads from $root, not from this leaf's value —
     * `->isOptional->toBeFalse()->isNullable` reads $root->isNullable,
     * not (bool)->isNullable. False right after a member access lets
     * a bare nested chain (`->a->b`) keep drilling into the leaf.
     * Mirrors real Pest's HigherOrderExpectation::$shouldReset.
     */
    private bool $shouldReset = false;

    /**
     * $message is `expect($value, 'message')`'s: shown on a failure of any
     * matcher on this value that was not given its own. Pest 5.4.0's
     * expect() takes one argument, so PHP drops the second and the
     * failure says nothing of it; a test that wrote one wants it read.
     *
     * @param TValue $value
     */
    public function __construct(
        public readonly mixed $value,
        private readonly string $message = '',
    ) {}

    // ── Modifiers ────────────────────────────────────────────────

    public function and(mixed $value): self
    {
        return new self($value);
    }

    /**
     * With a callback, runs it against an expectation of every item;
     * without one, returns an expectation whose following matchers
     * apply to every item (the `->each->toBeInt()` form).
     *
     * @param ?Closure(self): mixed $callback
     */
    public function each(?Closure $callback = null): self
    {
        if (!$callback instanceof Closure) {
            $each         = new self($this->value, $this->message);
            $each->spread = true;

            return $each;
        }

        foreach ($this->items('each()') as $item) {
            $callback(new self($item, $this->message));
        }

        return $this;
    }

    /**
     * One expectation per item, in iteration order: a closure receives
     * (expectation, key); any other value means toEqual. The counts
     * must agree — a silent partial match would hide missing items.
     */
    public function sequence(mixed ...$expectations): self
    {
        $items = $this->items('sequence()');

        if (count($items) !== count($expectations)) {
            Assert::fail(sprintf(
                'sequence() received %d expectations for %d items.',
                count($expectations),
                count($items),
            ));
        }

        $position = 0;

        foreach ($items as $key => $item) {
            $expected = $expectations[$position++];

            if ($expected instanceof Closure) {
                $expected(new self($item), $key);
            } else {
                (new self($item))->toEqual($expected);
            }
        }

        return $this;
    }

    /**
     * @param bool|Closure(): bool  $condition
     * @param Closure(self): mixed $callback
     */
    public function when(bool|Closure $condition, Closure $callback): self
    {
        $condition = $condition instanceof Closure ? $condition() : $condition;

        if ($condition) {
            $callback($this);
        }

        return $this;
    }

    /**
     * @param bool|Closure(): bool  $condition
     * @param Closure(self): mixed $callback
     */
    public function unless(bool|Closure $condition, Closure $callback): self
    {
        $condition = $condition instanceof Closure ? $condition() : $condition;

        return $this->when(!$condition, $callback);
    }

    /**
     * Asserts the value is a JSON string and continues the chain on
     * the decoded document.
     */
    public function json(): self
    {
        $this->assert(new IsJson());

        // IsJson has just refused anything but a JSON string.
        $json = $this->value;

        return new self(is_string($json) ? json_decode($json, true) : null);
    }

    /**
     * Runs the callback with this expectation — the spec's escape
     * hatch for asserting on a nested object mid-chain.
     *
     * @param Closure(self): mixed $callback
     */
    public function scoped(Closure $callback): self
    {
        $callback($this);

        return $this;
    }

    /**
     * Registers a custom matcher; inside the closure `$this` is the
     * expectation, so `$this->value` and the built-in matchers are
     * available. Global for the process, per the spec.
     *
     * @param non-empty-string $name
     * @param-closure-this self $extend
     */
    public function extend(string $name, Closure $extend): void
    {
        self::$extensions[$name] = $extend;
    }

    /**
     * The callable-method spelling of ->not (real Pest supports both:
     * `expect($x)->not->toBe($y)` and `expect($x)->not()->toBe($y)`)
     * — without this, `__call('not', [])` mistook it for an unknown
     * method forwarded to the underlying value, confirmed against a
     * real spatie/laravel-data test (`expect($array)->not()
     * ->toHaveKey(...)`).
     */
    public function not(): self
    {
        return $this->negate();
    }

    // ── Higher-order expectations ────────────────────────────────

    /**
     * `expect($user)->name` is `expect($user->name)`; on arrays the
     * name is a key. `->each` is the spread modifier; `->not` negates
     * exactly the next matcher.
     */
    public function __get(string $name): self
    {
        if ($name === 'each') {
            return $this->each();
        }

        if ($name === 'not') {
            return $this->negate();
        }

        $root  = $this->root ?? $this;
        $child = new self($this->member($this->shouldReset ? $root->value : $this->value, $name), $this->message);

        $child->root = $root;

        return $child;
    }

    /**
     * Custom matchers registered via extend() win; any other unknown
     * method call is forwarded to the underlying value and the chain
     * continues on its return value.
     *
     * A negated custom matcher runs in its positive form and passes
     * only when that fails, as Pest 5.4.0's OppositeExpectation::__call
     * does: `expect('a')->not->toBeA()` fails when toBeA holds. It ran
     * un-negated, so the negation was dropped and the test passed.
     *
     * @param list<mixed> $arguments
     */
    public function __call(string $name, array $arguments): self
    {
        $extension = self::$extensions[$name] ?? null;

        if ($extension !== null) {
            $bound = Closure::bind($extension, $this, self::class) ?? $extension;

            if (!$this->negated) {
                $bound(...$arguments);

                return $this;
            }

            $this->negated = false;

            try {
                $bound(...$arguments);
            } catch (AssertionFailedError) {
                $this->shouldReset = true;

                return $this;
            }

            // ✓ Pest 5.4.0's words: `Expecting 'served' not to be served .`
            throw new AssertionFailedError($this->opposite($this->value, [$name, $arguments]));
        }

        $root    = $this->root ?? $this;
        $subject = $this->shouldReset ? $root->value : $this->value;

        // ✓ Pest 5.3.3 errors here, naming the value's type as gettype() does.
        if (!is_object($subject)) {
            throw new BadMethodCallException(sprintf('Method [%s] does not exist in [%s].', $name, gettype($subject)));
        }

        $child       = new self($subject->{$name}(...$arguments), $this->message);
        $child->root = $root;

        return $child;
    }

    // ── Identity, equality, truthiness ───────────────────────────

    public function toBe(mixed $expected, string $message = ''): self
    {
        return $this->assert(new IsIdentical($expected), message: $message);
    }

    public function toEqual(mixed $expected, string $message = ''): self
    {
        return $this->assert(new IsEqual($expected), message: $message);
    }

    /** The spec lists both spellings; they are one matcher. */
    public function toBeEqual(mixed $expected): self
    {
        return $this->toEqual($expected);
    }

    public function toEqualCanonicalizing(mixed $expected, string $message = ''): self
    {
        return $this->assert(new IsEqual($expected, canonicalize: true), message: $message);
    }

    public function toBeEqualCanonicalizing(mixed $expected): self
    {
        return $this->toEqualCanonicalizing($expected);
    }

    public function toEqualWithDelta(mixed $expected, float $delta, string $message = ''): self
    {
        return $this->assert(new IsEqual($expected, delta: $delta), message: $message);
    }

    public function toBeEqualWithDelta(mixed $expected, float $delta): self
    {
        return $this->toEqualWithDelta($expected, $delta);
    }

    public function toBeTrue(string $message = ''): self
    {
        return $this->assert(new IsTrue(), message: $message);
    }

    public function toBeFalse(string $message = ''): self
    {
        return $this->assert(new IsFalse(), message: $message);
    }

    public function toBeNull(string $message = ''): self
    {
        return $this->assert(new IsNull(), message: $message);
    }

    public function toBeEmpty(string $message = ''): self
    {
        return $this->assert(new IsEmpty(), message: $message);
    }

    public function toBeTruthy(string $message = ''): self
    {
        return $this->assert(new Callback(static fn(mixed $value): bool => (bool) $value, 'is truthy'), message: $message);
    }

    public function toBeFalsy(string $message = ''): self
    {
        return $this->assert(new Callback(static fn(mixed $value): bool => (bool) $value === false, 'is falsy'), message: $message);
    }

    /**
     * Any Phase 2 constraint, applied directly — the shared engine is
     * the spec's "PHPUnit constraint" parameter here.
     */
    public function toMatchConstraint(Constraint $constraint, string $message = ''): self
    {
        return $this->assert($constraint, message: $message);
    }

    // ── Types ────────────────────────────────────────────────────

    /**
     * @param class-string $class
     */
    public function toBeInstanceOf(string $class, string $message = ''): self
    {
        return $this->assert(new IsInstanceOf($class), message: $message);
    }

    public function toBeArray(string $message = ''): self
    {
        return $this->assert(new IsType(ValueType::Array), message: $message);
    }

    public function toBeList(string $message = ''): self
    {
        return $this->assert(new IsList(), message: $message);
    }

    /**
     * The value fits a PHPStan type string (D-131):
     * `expect($json)->toMatchShape('array{id: positive-int, tags: list<string>}')`.
     * Checked here at run time; narrowed to the same type for the
     * analyser, the chain's value and the subject alike.
     */
    public function toMatchShape(string $shape): self
    {
        return $this->assert(new MatchesShape($shape));
    }

    public function toBeBool(string $message = ''): self
    {
        return $this->assert(new IsType(ValueType::Bool), message: $message);
    }

    public function toBeCallable(string $message = ''): self
    {
        return $this->assert(new IsType(ValueType::Callable), message: $message);
    }

    public function toBeFloat(string $message = ''): self
    {
        return $this->assert(new IsType(ValueType::Float), message: $message);
    }

    public function toBeInt(string $message = ''): self
    {
        return $this->assert(new IsType(ValueType::Int), message: $message);
    }

    public function toBeIterable(string $message = ''): self
    {
        return $this->assert(new IsType(ValueType::Iterable), message: $message);
    }

    public function toBeNumeric(string $message = ''): self
    {
        return $this->assert(new IsType(ValueType::Numeric), message: $message);
    }

    public function toBeObject(string $message = ''): self
    {
        return $this->assert(new IsType(ValueType::Object), message: $message);
    }

    public function toBeResource(string $message = ''): self
    {
        return $this->assert(new IsType(ValueType::Resource), message: $message);
    }

    public function toBeScalar(string $message = ''): self
    {
        return $this->assert(new IsType(ValueType::Scalar), message: $message);
    }

    public function toBeString(string $message = ''): self
    {
        return $this->assert(new IsType(ValueType::String), message: $message);
    }

    public function toBeNan(string $message = ''): self
    {
        return $this->assert(new IsNan(), message: $message);
    }

    public function toBeInfinite(string $message = ''): self
    {
        return $this->assert(new IsInfinite(), message: $message);
    }

    // ── Comparison ───────────────────────────────────────────────

    public function toBeGreaterThan(mixed $expected, string $message = ''): self
    {
        return $this->assert(new GreaterThan($expected), message: $message);
    }

    /** ✓ Pest 5.3.3, as PHPUnit: equal or greater, `1 is equal to 5 or is greater than 5`. */
    public function toBeGreaterThanOrEqual(mixed $expected, string $message = ''): self
    {
        return $this->assert(new LogicalOr(new IsEqual($expected), new GreaterThan($expected)), message: $message);
    }

    public function toBeLessThan(mixed $expected, string $message = ''): self
    {
        return $this->assert(new LessThan($expected), message: $message);
    }

    public function toBeLessThanOrEqual(mixed $expected, string $message = ''): self
    {
        return $this->assert(new LogicalOr(new IsEqual($expected), new LessThan($expected)), message: $message);
    }

    /**
     * Inclusive on both ends; works on anything PHP can order —
     * numbers, strings, DateTimeInterface.
     */
    public function toBeBetween(mixed $lowest, mixed $highest, string $message = ''): self
    {
        // ✓ Pest 5.3.3 checks the lower bound and then the upper, each as PHPUnit words it.
        return $this->assert(new Callback(
            static fn(mixed $value): bool => $value >= $lowest && $value <= $highest,
            'is between ' . Exporter::describe($lowest) . ' and ' . Exporter::describe($highest),
            static fn(mixed $value): string => $value >= $lowest
                ? sprintf('Failed asserting that %s is equal to %2$s or is less than %2$s.', PhpUnitExporter::export($value), PhpUnitExporter::export($highest))
                : sprintf('Failed asserting that %s is equal to %2$s or is greater than %2$s.', PhpUnitExporter::export($value), PhpUnitExporter::export($lowest)),
        ), message: $message);
    }

    /**
     * @param list<mixed> $values
     */
    public function toBeIn(array $values, string $message = ''): self
    {
        // ✓ Pest 5.3.3 asks the list: `an array contains 1.`
        return $this->assert(new Callback(
            static fn(mixed $value): bool => in_array($value, $values, true),
            'is in the expected list',
            static fn(mixed $value): string => sprintf('Failed asserting that an array contains %s.', PhpUnitExporter::export($value)),
        ), message: $message);
    }

    // ── Strings ──────────────────────────────────────────────────

    /**
     * @param non-empty-string $prefix
     */
    public function toStartWith(string $prefix, string $message = ''): self
    {
        return $this->assert(new StringStartsWith($prefix), message: $message);
    }

    /**
     * @param non-empty-string $suffix
     */
    public function toEndWith(string $suffix, string $message = ''): self
    {
        return $this->assert(new StringEndsWith($suffix), message: $message);
    }

    /**
     * @param non-empty-string $pattern
     */
    public function toMatch(string $pattern, string $message = ''): self
    {
        return $this->assert(new MatchesRegularExpression($pattern), message: $message);
    }

    /** ✓ Pest 5.3.3 asks for a string first, and says so: `true is of type string`. */
    public function toBeJson(string $message = ''): self
    {
        if (!$this->negated && !$this->spread && !is_string($this->value)) {
            return $this->assert(new IsType(ValueType::String), message: $message);
        }

        return $this->assert(new IsJson(), message: $message);
    }

    public function toBeUrl(string $message = ''): self
    {
        return $this->assert(new Callback(
            static fn(mixed $value): bool => is_string($value) && filter_var($value, FILTER_VALIDATE_URL) !== false,
            'is a URL',
        ), SubjectRule::ReadableAsString, message: $message);
    }

    public function toBeUuid(string $message = ''): self
    {
        return $this->assert(new Callback(
            static fn(mixed $value): bool => is_string($value) && preg_match(self::UUID_PATTERN, $value) === 1,
            'is a UUID',
        ), SubjectRule::IsString, message: $message);
    }

    public function toBeUlid(string $message = ''): self
    {
        return $this->assert(new Callback(
            static fn(mixed $value): bool => is_string($value) && preg_match(self::ULID_PATTERN, $value) === 1,
            'is a ULID',
        ), SubjectRule::IsString, message: $message);
    }

    public function toBeEmail(string $message = ''): self
    {
        return $this->assert(new Callback(
            static fn(mixed $value): bool => is_string($value) && filter_var($value, FILTER_VALIDATE_EMAIL) !== false,
            'is an email address',
        ), SubjectRule::ReadableAsString, message: $message);
    }

    /**
     * A hostname: valid host syntax, one label or many. `localhost` and
     * `db-1.internal` both qualify — this asks whether a name *could*
     * address a host, not whether it is registrable.
     */
    public function toBeHostname(string $message = ''): self
    {
        return $this->assert($this->reduced(
            static fn(string $subject): mixed => filter_var($subject, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME),
            new LogicalNot(new IsEmpty()),
            'is a hostname',
        ), SubjectRule::IsString, message: $message);
    }

    /**
     * A domain name: a hostname with more than one label. The single dot
     * is the whole distinction against toBeHostname() — measured against
     * the incumbent, the two agree on every input except `localhost`,
     * which is a hostname and not a domain. Nothing here asks for a
     * plausible top-level domain: `127.0.0.1` and `example.` are both
     * domains to the incumbent, and a stricter reading would fail
     * suites that pass there.
     */
    public function toBeDomain(string $message = ''): self
    {
        return $this->assert(new Callback(
            static fn(mixed $value): bool => is_string($value)
                && filter_var($value, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false
                && str_contains($value, '.'),
            'is a domain name',
        ), SubjectRule::IsString, message: $message);
    }

    public function toBeIpAddress(string $message = ''): self
    {
        return $this->assert(new Callback(
            static fn(mixed $value): bool => is_string($value) && filter_var($value, FILTER_VALIDATE_IP) !== false,
            'is an IP address',
        ), SubjectRule::IsString, message: $message);
    }

    public function toBeMacAddress(string $message = ''): self
    {
        return $this->assert(new Callback(
            static fn(mixed $value): bool => is_string($value) && filter_var($value, FILTER_VALIDATE_MAC) !== false,
            'is a MAC address',
        ), SubjectRule::IsString, message: $message);
    }

    /**
     * Sluggable: reducing the value to a URL segment leaves something
     * behind. This is the incumbent's meaning and not the obvious one —
     * `'run tests'`, `'a@b'` and `'---a---'` all pass, because each
     * still yields a slug. The strict "already in slug form" reading is
     * spelled toBeKebabCase(), and giving two names one meaning would
     * leave the incumbent's suites failing here for no reason.
     *
     * Nothing is transliterated, which is why `'ß'` and `'日本'` fail:
     * they reduce to nothing at all.
     *
     * `'0'` fails and `'9'` passes, matching the incumbent, and that is
     * not a special case either engine wrote down. The predicate is
     * "reduces to a NON-EMPTY slug", and emptiness is [IsEmpty] --
     * `empty('0')` is true in PHP, so `'0'` fails for exactly the reason
     * `'!!!'`, `'---'` and `'   '` do, all four with the same message,
     * while `'00'` passes. Measured in both engines.
     *
     * This used to be a hand-written `$slug !== ''` plus a quirk that
     * restored the incumbent's answer, on the reading that rejecting
     * `'0'` was a falsy-string bug. Composing the primitive instead
     * makes the incumbent's answer fall out, and the quirk had nothing
     * left to bridge.
     */
    public function toBeSlug(string $message = ''): self
    {
        return $this->assert($this->reduced(
            static fn(string $subject): string => trim((string) preg_replace('/[^a-zA-Z0-9]+/', '-', $subject), '-'),
            new LogicalNot(new IsEmpty()),
            'can be converted to a slug',
        ), SubjectRule::ReadableAsString, message: $message);
    }

    /**
     * Hexadecimal digits, either case, and nothing else. The `0x` prefix
     * is rejected — measured against the incumbent, which takes `'ff'`
     * and `'FF'` and refuses `'0xff'`. Accepting the prefix would pass
     * suites the incumbent fails, the more expensive direction to be
     * wrong in.
     */
    public function toBeHexadecimal(string $message = ''): self
    {
        return $this->assert(new Callback(
            static fn(mixed $value): bool => is_string($value) && $value !== '' && ctype_xdigit($value),
            'is hexadecimal',
        ), SubjectRule::IsString, message: $message);
    }


    /**
     * The arch matchers, and the one reading D1 settles.
     *
     * A subject is resolved the way `arch()` resolves a target — the
     * declared symbol it names, PLUS everything beneath it in the
     * configured source — through the one rule both spellings share, so
     * they cannot drift into meaning different things by the same
     * words. That subsumes the value reading rather than competing with
     * it: `expect(Foo::class)` resolves to exactly `{Foo}`, which is the
     * same answer asking about the string itself gave.
     *
     * A symbol outside the configured source still answers for itself.
     * Pure targeting would have said "not in your source, therefore
     * nothing to check" about a vendor class someone named on purpose.
     *
     * **An empty match passes, and warns.** That is the incumbent's
     * behaviour — measured: an arch expectation matching nothing passes
     * vacuously there — so a Pest suite gets Pest's verdict and Pest's
     * exit code. Crucible disagrees out loud instead of silently: the
     * warning names the target, `--fail-on-warning` turns it into a
     * failure, and D-088's position that a rule targeting nothing
     * enforces nothing stays available without being imposed on a
     * borrowed suite.
     *
     * The empty case short-circuits BEFORE negation reaches it, but only
     * once negation has become a predicate of its own. ✓ Measured
     * 2026-09-07: a hand-written `not->` form is an ordinary rule, so an
     * empty layer passes it vacuously; the `__call` fallback runs the
     * positive rule and fails when it passes, so there an empty layer is
     * a FAILURE. `toBeCasedCorrectly` is the only arch matcher on it.
     *
     * ✓ `->not` is not a logical inversion here. pest 5.1.1's
     * OppositeExpectation hand-writes a SECOND per-class predicate per
     * matcher and asserts it over every target, keeping the universal
     * quantifier. A matcher with no $negated form keeps the inversion,
     * which is what the incumbent's `__call` fallback does.
     *
     * @param Closure(class-string): bool  $predicate
     * @param non-empty-string             $description
     * @param ?Closure(class-string): bool $negated     the incumbent's own `not->` predicate, where it has one
     * @param ?non-empty-string            $negatedDescription
     */
    private function arch(
        Closure $predicate,
        string $description,
        ?Closure $negated = null,
        ?string $negatedDescription = null,
    ): self {
        if ($this->negated && $negated instanceof Closure) {
            $this->negated = false;
            $predicate     = $negated;
            $description   = $negatedDescription ?? $description;
        }

        return $this->archOverTargets(static fn(array $targets): Closure => $predicate, $description);
    }

    /**
     * The same, for a matcher whose answer depends on the whole target
     * set rather than on one class at a time: the dependency matchers,
     * where a reference between two TARGETED classes does not cross the
     * boundary the rule is about. The factory is called once the
     * targets are known, so the set is the resolved one even when the
     * subject is spread.
     *
     * @param Closure(list<class-string>): (Closure(class-string): bool) $factory
     * @param non-empty-string                                           $description
     */
    private function archOverTargets(Closure $factory, string $description): self
    {
        if (is_string($this->value) && $this->value !== '' && !$this->spread && self::targetsOf($this->value) === []) {
            trigger_error(
                sprintf('Nothing matches %s, so this expectation asserts nothing.', $this->value),
                E_USER_WARNING,
            );

            // Still negated means no `not->` predicate to swap in, so the
            // incumbent is on __call and inverts the vacuous pass.
            if (!$this->negated) {
                $this->shouldReset = true;

                return $this;
            }
        }

        return $this->assert(new Callback(
            static function (mixed $value) use ($factory): bool {
                if (!is_string($value) || $value === '') {
                    return false;
                }

                $targets = self::targetsOf($value);

                if ($targets === []) {
                    return true;
                }

                $predicate = $factory($targets);

                foreach ($targets as $class) {
                    if (!$predicate($class)) {
                        return false;
                    }
                }

                return true;
            },
            $description,
        ));
    }

    /**
     * The dependency and documentation matchers, in the pest spelling.
     *
     * Every one of these delegates to {@see ArchPredicates}, which is
     * also what `arch()` calls — one implementation to be right or
     * wrong, so the two spellings cannot answer differently. The
     * alternative was a second copy per matcher, which is how one
     * verdict classification became five and produced a false green
     * (D-108).
     */
    public function toExtendNothing(): self
    {
        return $this->arch(
            ArchPredicates::extendsNothing(),
            'extends nothing',
            ArchPredicates::extendsSomething(),
            'extends a class',
        );
    }

    public function toImplementNothing(): self
    {
        return $this->arch(
            ArchPredicates::implementsNothing(),
            'implements nothing',
            ArchPredicates::implementsSomething(),
            'implements an interface',
        );
    }

    public function toUseStrictTypes(): self
    {
        return $this->arch(
            ArchPredicates::declaresStrictTypes(Architecture::universe()),
            'declares strict types',
            ArchPredicates::declaresNoStrictTypes(Architecture::universe()),
            'declares no strict types',
        );
    }

    public function toUseStrictEquality(): self
    {
        return $this->arch(
            ArchPredicates::usesStrictEquality(Architecture::universe()),
            'uses strict equality',
            ArchPredicates::usesNoStrictEquality(Architecture::universe()),
            'uses no strict equality',
        );
    }

    public function toBeCasedCorrectly(): self
    {
        return $this->arch(ArchPredicates::casedCorrectly(Architecture::universe()), 'is named as its path implies');
    }

    public function toHaveMethodsDocumented(): self
    {
        return $this->arch(
            ArchPredicates::documentsMethods(Architecture::universe()),
            'documents its methods',
            ArchPredicates::documentsNoMethods(Architecture::universe()),
            'documents none of its methods',
        );
    }

    public function toHavePropertiesDocumented(): self
    {
        return $this->arch(
            ArchPredicates::documentsProperties(Architecture::universe()),
            'documents its properties',
            ArchPredicates::documentsNoProperties(Architecture::universe()),
            'documents none of its properties',
        );
    }

    /** Nothing it references crosses out of the target into the source. */
    public function toUseNothing(): self
    {
        $this->refuseNegatedDependency('toUseNothing');

        return $this->archOverTargets(
            static fn(array $targets): Closure => ArchPredicates::referencesNothingOwn(Architecture::universe(), $targets),
            'uses nothing from the source',
        );
    }

    /** Nothing outside the target references it. */
    public function toBeUsedInNothing(): self
    {
        $this->refuseNegatedDependency('toBeUsedInNothing');

        return $this->archOverTargets(
            static fn(array $targets): Closure => ArchPredicates::usedByNothing(Architecture::universe(), $targets),
            'is used by nothing in the source',
        );
    }

    /**
     * Pest has no negated spelling for these two, so neither has this.
     *
     * ✓ Measured 2026-09-06 against pest 5.1.1:
     * `expect(...)->not->toUseNothing()` raises
     * `Pest\Exceptions\InvalidExpectation: The expectation
     * [not->toUseNothing] does not exist`, and the same for
     * `toBeUsedInNothing`. They are the ONLY two arch matchers it
     * refuses that way — `not->toBeFinal`, `not->toHavePropertiesDocumented`
     * and the rest all invert normally, so this is a hole in the
     * incumbent's surface rather than a rule about arch matchers.
     *
     * Answering where the incumbent refuses is not a better dialect,
     * it is a different one. The Pest dialect's job is Pest's answers,
     * and 50 cells of the arch grid were Crucible inventing a spelling
     * a Pest suite cannot contain.
     *
     * @param non-empty-string $matcher
     */
    private function refuseNegatedDependency(string $matcher): void
    {
        if (!$this->negated) {
            return;
        }

        $this->negated     = false;
        $this->shouldReset = true;

        throw new InvalidExpectationValue(sprintf(
            'The expectation [not->%s] does not exist.',
            $matcher,
        ));
    }

    /**
     * @return list<class-string>
     */
    private static function targetsOf(string $target): array
    {
        $found = Architecture::universe()->matching($target);

        // A symbol the configured source does not hold still answers for
        // itself: naming a vendor class is a question about that class,
        // not about your architecture.
        if (!in_array($target, $found, true)
            && (class_exists($target) || interface_exists($target) || trait_exists($target))) {
            /** @var class-string $target */
            $found[] = $target;
        }

        return $found;
    }

    // -- architecture presets (D-066): class-shape matchers over a
    // class-string subject — reflection at match time, negation free
    // through ->not like every other matcher. The full arch()
    // namespace-sweeping tier stays a declined subsystem (recorded).

    public function toBeFinal(): self
    {
        // ✓ pest 5.1.1: `! enum_exists($object->name) && … isFinal()`.
        // A PHP enum reflects as final, so without the exclusion the
        // two engines answer differently about every enum in the
        // source — the incumbent calls this "not a final class"
        // rather than "final by construction", the same distinction
        // it already draws for readonly.
        return $this->archClassFlag(static fn(ReflectionClass $class): bool => $class->isFinal(), 'final');
    }

    public function toBeAbstract(): self
    {
        // interface_exists() too, not class_exists() alone. ✓ pest
        // 5.1.1, 2026-09-06: it reflects whatever its object
        // description holds and asks `isAbstract()`, and PHP answers
        // TRUE for an interface — so `expect('…\Interfaces')
        // ->toBeAbstract()` passes there. Gating on class_exists()
        // made Crucible answer no to the same source.
        return $this->arch(
            static fn(string $class): bool => (class_exists($class) || interface_exists($class))
                && (new ReflectionClass($class))->isAbstract(),
            'is an abstract class',
            static fn(string $class): bool => !(new ReflectionClass($class))->isAbstract(),
            'is not an abstract class',
        );
    }

    public function toBeReadonly(): self
    {
        // ✓ The incumbent excludes enums explicitly
        // (`!enum_exists(...) && ...->isReadOnly()`), so an enum is not
        // readonly here either — immutable by construction is not the
        // same claim.
        return $this->archClassFlag(static fn(ReflectionClass $class): bool => $class->isReadOnly(), 'readonly');
    }

    /**
     * A class flag as the incumbent asks it, enums excluded. ✓ The
     * exclusion is on BOTH sides upstream: an enum fails the matcher and
     * its `not->` alike.
     *
     * @param Closure(ReflectionClass<object>): bool $flag
     * @param non-empty-string                       $adjective
     */
    private function archClassFlag(Closure $flag, string $adjective): self
    {
        return $this->arch(
            static fn(string $class): bool => !enum_exists($class) && class_exists($class) && $flag(new ReflectionClass($class)),
            "is a {$adjective} class",
            static fn(string $class): bool => !enum_exists($class) && !$flag(new ReflectionClass($class)),
            "is not a {$adjective} class",
        );
    }

    public function toBeInterface(): self
    {
        return $this->arch(
            static fn(string $class): bool => interface_exists($class),
            'is an interface',
            static fn(string $class): bool => !interface_exists($class),
            'is not an interface',
        );
    }

    /** Plural reads correctly over a namespace; the incumbent aliases it too. */
    public function toBeInterfaces(): self
    {
        return $this->toBeInterface();
    }

    public function toBeEnum(): self
    {
        return $this->arch(
            static fn(string $class): bool => enum_exists($class),
            'is an enum',
            static fn(string $class): bool => !enum_exists($class),
            'is not an enum',
        );
    }

    public function toBeEnums(): self
    {
        return $this->toBeEnum();
    }

    public function toBeTrait(): self
    {
        return $this->arch(
            static fn(string $class): bool => trait_exists($class),
            'is a trait',
            static fn(string $class): bool => !trait_exists($class),
            'is not a trait',
        );
    }

    public function toBeTraits(): self
    {
        return $this->toBeTrait();
    }

    /**
     * @param class-string $parent
     */
    public function toExtend(string $parent): self
    {
        return $this->assert(new Callback(
            static fn(mixed $value): bool => is_string($value) && is_subclass_of($value, $parent),
            sprintf('extends %s', $parent),
        ));
    }

    /**
     * @param class-string $interface
     */
    public function toImplement(string $interface): self
    {
        return $this->assert(new Callback(
            static function (mixed $value) use ($interface): bool {
                if (!is_string($value) || (!class_exists($value) && !interface_exists($value))) {
                    return false;
                }

                $implements = class_implements($value);

                return $implements !== false && in_array($interface, $implements, true);
            },
            sprintf('implements %s', $interface),
        ));
    }

    /**
     * @param class-string $trait
     */
    public function toUseTrait(string $trait): self
    {
        return $this->assert(new Callback(
            static function (mixed $value) use ($trait): bool {
                if (!is_string($value) || !class_exists($value)) {
                    return false;
                }

                $parents = class_parents($value);

                return array_any(
                    [$value, ...array_values($parents === false ? [] : $parents)],
                    static function (string $class) use ($trait): bool {
                        $uses = class_uses($class);

                        return $uses !== false && in_array($trait, $uses, true);
                    },
                );
            },
            sprintf('uses the trait %s', $trait),
        ));
    }

    /**
     * @param non-empty-string $method
     */
    public function toHaveMethod(string $method): self
    {
        return $this->assert(new Callback(
            static fn(mixed $value): bool => is_string($value) && method_exists($value, $method),
            sprintf('declares the method %s()', $method),
        ));
    }

    /**
     * An array, not a variadic — the incumbent's signature, and the one
     * a ported suite will be written against.
     *
     * @param list<non-empty-string> $methods
     */
    public function toHaveMethods(array $methods): self
    {
        return $this->assert(new Callback(
            static fn(mixed $value): bool => is_string($value) && array_all(
                $methods,
                static fn(string $method): bool => method_exists($value, $method),
            ),
            sprintf('declares the methods %s', implode(', ', array_map(
                static fn(string $method): string => $method . '()',
                $methods,
            ))),
        ));
    }

    /**
     * A class, and only a class. `class_exists()` answers true for an
     * enum, so an enum would otherwise satisfy both this and
     * toBeEnum() — which makes neither of them mean anything.
     */
    public function toBeClass(): self
    {
        return $this->arch(
            static fn(string $class): bool => class_exists($class) && !enum_exists($class),
            'is a class',
            // ✓ `! class_exists()` alone upstream, and that is true for an
            // enum — so an enum fails both forms here too.
            static fn(string $class): bool => !class_exists($class),
            'is not a class',
        );
    }

    public function toBeClasses(): self
    {
        return $this->toBeClass();
    }

    public function toBeIntBackedEnum(): self
    {
        return $this->arch(
            static fn(string $class): bool => self::enumBackedBy($class) === 'int',
            'is an int-backed enum',
            static fn(string $class): bool => self::enumBackedBy($class) !== 'int',
            'is not an int-backed enum',
        );
    }

    public function toBeIntBackedEnums(): self
    {
        return $this->toBeIntBackedEnum();
    }

    public function toBeStringBackedEnum(): self
    {
        return $this->arch(
            static fn(string $class): bool => self::enumBackedBy($class) === 'string',
            'is a string-backed enum',
            static fn(string $class): bool => self::enumBackedBy($class) !== 'string',
            'is not a string-backed enum',
        );
    }

    public function toBeStringBackedEnums(): self
    {
        return $this->toBeStringBackedEnum();
    }

    /**
     * Invokable: `$subject(...)` is callable because `__invoke` exists.
     * Takes a class name or an instance, so a closure passes too.
     */
    public function toBeInvokable(): self
    {
        // An ARCH matcher, not a value one. ✓ pest 5.1.1, 2026-09-06:
        // `Targeted::make(…, $object->reflectionClass->hasMethod('__invoke'))`
        // — it resolves a namespace to a set and asks about each member.
        // Crucible had it as a Callback over the raw subject, so
        // `expect('ArchFixture\Kind\Invokable')->toBeInvokable()` asked
        // whether the NAMESPACE STRING had an __invoke method and said
        // no. It was excluded from the value grid as arch and
        // implemented as a value matcher, which is exactly the gap
        // between the two axes that let this stand.
        return $this->arch(
            static fn(string $class): bool => (class_exists($class) || interface_exists($class))
                && (new ReflectionClass($class))->hasMethod('__invoke'),
            'is invokable',
            static fn(string $class): bool => !(new ReflectionClass($class))->hasMethod('__invoke'),
            'is not invokable',
        );
    }

    /**
     * @param class-string $attribute
     */
    public function toHaveAttribute(string $attribute): self
    {
        return $this->assert(new Callback(
            static fn(mixed $value): bool => is_string($value)
                && (class_exists($value) || interface_exists($value) || enum_exists($value) || trait_exists($value))
                && (new ReflectionClass($value))->getAttributes($attribute) !== [],
            sprintf('carries the attribute %s', $attribute),
        ));
    }

    /**
     * Declares a constructor of its own. An inherited one counts —
     * reflection reports it, and a subclass that inherits a constructor
     * genuinely has one.
     */
    public function toHaveConstructor(): self
    {
        return $this->arch(
            static fn(string $class): bool => (class_exists($class) || enum_exists($class))
                && (new ReflectionClass($class))->getConstructor() instanceof ReflectionMethod,
            'has a constructor',
            static fn(string $class): bool => !(new ReflectionClass($class))->hasMethod('__construct'),
            'has no constructor',
        );
    }

    public function toHaveDestructor(): self
    {
        return $this->arch(
            static fn(string $class): bool => method_exists($class, '__destruct'),
            'has a destructor',
            static fn(string $class): bool => !method_exists($class, '__destruct'),
            'has no destructor',
        );
    }

    public function toBeAlpha(string $message = ''): self
    {
        return $this->assert(new Callback(
            static function (mixed $value): bool {
                $subject = self::stringify($value);

                return $subject !== null && ctype_alpha($subject);
            },
            'contains only alphabetic characters',
        ), SubjectRule::ReadableAsString, message: $message);
    }

    public function toBeAlphaNumeric(string $message = ''): self
    {
        return $this->assert(new Callback(
            static function (mixed $value): bool {
                $subject = self::stringify($value);

                return $subject !== null && ctype_alnum($subject);
            },
            'contains only alphanumeric characters',
        ), SubjectRule::ReadableAsString, message: $message);
    }

    public function toBeDigits(string $message = ''): self
    {
        return $this->assert(new Callback(
            static function (mixed $value): bool {
                $subject = self::stringify($value);

                return $subject !== null && ctype_digit($subject);
            },
            'contains only digits',
        ), SubjectRule::ReadableAsString, message: $message);
    }

    public function toBeLowercase(string $message = ''): self
    {
        return $this->assert(new Callback(
            static function (mixed $value): bool {
                $subject = self::stringify($value);

                if ($subject === null) {
                    return false;
                }

                return ctype_lower($subject);
            },
            'is lowercase',
        ), SubjectRule::ReadableAsString, message: $message);
    }

    public function toBeUppercase(string $message = ''): self
    {
        return $this->assert(new Callback(
            static function (mixed $value): bool {
                $subject = self::stringify($value);

                if ($subject === null) {
                    return false;
                }

                return ctype_upper($subject);
            },
            'is uppercase',
        ), SubjectRule::ReadableAsString, message: $message);
    }

    // Pest's case matcher names, one public method each, each a single
    // delegation: phpcpd reads them and the key-case family below as one
    // copy, so both runs are marked rather than folded.
    // phpcpd-ignore-start
    public function toBeCamelCase(string $message = ''): self
    {
        return $this->assert($this->caseConstraint('camelCase'), SubjectRule::ReadableAsString, message: $message);
    }

    public function toBeKebabCase(string $message = ''): self
    {
        return $this->assert($this->caseConstraint('kebab-case'), SubjectRule::ReadableAsString, message: $message);
    }

    public function toBeSnakeCase(string $message = ''): self
    {
        return $this->assert($this->caseConstraint('snake_case'), SubjectRule::ReadableAsString, message: $message);
    }

    public function toBeStudlyCase(string $message = ''): self
    {
        return $this->assert($this->caseConstraint('StudlyCase'), SubjectRule::ReadableAsString, message: $message);
    }
    // phpcpd-ignore-end

    // ── Filesystem ───────────────────────────────────────────────

    public function toBeDirectory(string $message = ''): self
    {
        return $this->assert(new DirectoryExists(), message: $message);
    }

    public function toBeReadableDirectory(string $message = ''): self
    {
        return $this->assertPath(new DirectoryExists(), is_readable(...), 'is a readable directory', $message);
    }

    public function toBeWritableDirectory(string $message = ''): self
    {
        return $this->assertPath(new DirectoryExists(), is_writable(...), 'is a writable directory', $message);
    }

    public function toBeFile(string $message = ''): self
    {
        return $this->assert(new FileExists(), message: $message);
    }

    public function toBeReadableFile(string $message = ''): self
    {
        return $this->assertPath(new FileExists(), is_readable(...), 'is a readable file', $message);
    }

    public function toBeWritableFile(string $message = ''): self
    {
        return $this->assertPath(new FileExists(), is_writable(...), 'is a writable file', $message);
    }

    /**
     * The subject is a path of the kind `$exists` names, and `$access`
     * holds for it.
     *
     * @param Closure(string): bool $access
     */
    private function assertPath(PathConstraint $exists, Closure $access, string $description, string $message): self
    {
        return $this->assert(new Callback(
            static fn(mixed $value): bool => $exists->matches($value) && is_string($value) && $access($value),
            $description,
        ), message: $message);
    }

    // ── Collections ──────────────────────────────────────────────

    /**
     * Strings check substrings; everything else checks membership —
     * per the pest spec's dual behavior. Each subject chooses, so
     * `->each` over strings searches each string (ContainsNeedle).
     */
    public function toContain(mixed ...$needles): self
    {
        if ($this->negated) {
            return $this->assertNegatedCompound(
                function () use ($needles): void {
                    foreach ($needles as $needle) {
                        $this->assert(new ContainsNeedle($needle, self::stringify($needle)), SubjectRule::IsStringOrIterable);
                    }
                },
                'contains all of ' . Exporter::export($needles),
            );
        }

        foreach ($needles as $needle) {
            $this->assert(new ContainsNeedle($needle, self::stringify($needle)), SubjectRule::IsStringOrIterable);
        }

        return $this;
    }

    /**
     * Membership by loose equality — objects need not be the same instance.
     *
     * The refusal comes before any needle. Measured, the incumbent
     * declines `expect('a1')->toContainEqual()` with no needle at all, a
     * string included, where toContain() reads a string by substring.
     */
    public function toContainEqual(mixed ...$needles): self
    {
        foreach ($this->subjects() as $subject) {
            $this->refuse($subject, SubjectRule::IsIterable);
        }

        if ($this->negated) {
            return $this->assertNegatedCompound(
                function () use ($needles): void {
                    foreach ($needles as $needle) {
                        $this->assert(new TraversableContains($needle, strict: false));
                    }
                },
                'contains all of ' . Exporter::export($needles),
            );
        }

        foreach ($needles as $needle) {
            $this->assert(new TraversableContains($needle, strict: false));
        }

        return $this;
    }

    /**
     * @param class-string $class
     */
    public function toContainOnlyInstancesOf(string $class, string $message = ''): self
    {
        return $this->assert(new TraversableContainsOnlyInstancesOf($class), message: $message);
    }

    public function toHaveCount(int $count, string $message = ''): self
    {
        return $this->assert(new HasCount($count), message: $message);
    }

    /** String length for strings, element count for everything countable. */
    public function toHaveLength(int $length, string $message = ''): self
    {
        // ✓ Pest 5.3.3 compares the length as equal: `3 matches expected 2.`
        if (is_string($this->value)) {
            return $this->assert(new Callback(
                static fn(mixed $value): bool => is_string($value) && mb_strlen($value) === $length,
                sprintf('has length %d', $length),
                static fn(mixed $value): string => sprintf('Failed asserting that %s matches expected %s.', PhpUnitExporter::export(is_string($value) ? mb_strlen($value) : $value), PhpUnitExporter::export($length)),
            ), message: $message);
        }

        return $this->assert(new HasCount($length), message: $message);
    }

    public function toHaveSameSize(mixed $expected, string $message = ''): self
    {
        if (!is_countable($expected) && !is_iterable($expected)) {
            Assert::fail('toHaveSameSize() expects a countable or iterable to compare against.');
        }

        $size = is_countable($expected)
            ? count($expected)
            : count(iterator_to_array($expected, preserve_keys: false));

        return $this->assert(new HasCount($size), message: $message);
    }

    /**
     * A dot in the key traverses nested arrays, per the spec; the
     * optional value is compared with toEqual semantics.
     */
    public function toHaveKey(int|string $key, mixed $value = Absent::Value, string $message = ''): self
    {
        $checkValue = $value !== Absent::Value;

        if (is_string($key) && str_contains($key, '.')) {
            return $this->assert(new Callback(
                static function (mixed $subject) use ($key, $value, $checkValue): bool {
                    [$found, $member] = self::dotGet($subject, $key);

                    return $found && (!$checkValue || (new IsEqual($value))->matches($member));
                },
                sprintf("has the key '%s'", $key) . ($checkValue ? ' with the expected value' : ''),
            ), message: $message);
        }

        // ✓ Pest 5.3.3 negates the whole call: a key with another value is not "having" it.
        if ($this->negated && $checkValue) {
            return $this->assertNegatedCompound(fn(): mixed => $this->toHaveKey($key, $value), sprintf("has the key '%s' with the expected value", $key));
        }

        // ✓ Pest 5.3.3 words a missing key itself: `an array has the key [x]`, no period.
        $this->assert($this->negated ? new ArrayHasKey($key) : new Callback(
            static fn(mixed $subject): bool => (new ArrayHasKey($key))->evaluate($subject, '', true) === true,
            'has the key ' . PhpUnitExporter::export($key),
            static fn(): string => sprintf('Failed asserting that an array has the key [%s]', $key),
        ), message: $message);

        if ($checkValue && is_array($this->value)) {
            (new self($this->value[$key] ?? null))->toEqual($value, $message);
        }

        return $this;
    }

    /**
     * A list of keys, or key => value pairs (string keys with a dot
     * traverse, as in toHaveKey).
     *
     * @param array<array-key, mixed> $keys
     */
    public function toHaveKeys(array $keys, string $message = ''): self
    {
        if ($this->negated) {
            return $this->assertNoneFound($keys, function (int|string $key, mixed $value): array {
                if (is_int($key) && (is_string($value) || is_int($value))) {
                    return [$value, fn(): mixed => $this->toHaveKey($value)];
                }

                return [$key, fn(): mixed => $this->toHaveKey($key, $value)];
            });
        }

        foreach ($keys as $key => $value) {
            if (is_int($key) && (is_string($value) || is_int($value))) {
                $this->toHaveKey($value, message: $message);
            } else {
                $this->toHaveKey($key, $value, $message);
            }
        }

        return $this;
    }

    public function toHaveCamelCaseKeys(string $message = ''): self
    {
        return $this->assert($this->keyCaseConstraint('camelCase'), SubjectRule::IsIterable, message: $message);
    }

    public function toHaveKebabCaseKeys(string $message = ''): self
    {
        return $this->assert($this->keyCaseConstraint('kebab-case'), SubjectRule::IsIterable, message: $message);
    }

    public function toHaveSnakeCaseKeys(string $message = ''): self
    {
        return $this->assert($this->keyCaseConstraint('snake_case'), SubjectRule::IsIterable, message: $message);
    }

    public function toHaveStudlyCaseKeys(string $message = ''): self
    {
        return $this->assert($this->keyCaseConstraint('StudlyCase'), SubjectRule::IsIterable, message: $message);
    }

    /**
     * The actual array must contain every key => value pair of the subset.
     *
     * @param array<array-key, mixed> $array
     */
    public function toMatchArray(array $array, string $message = ''): self
    {
        return $this->assert(new Callback(
            static function (mixed $subject) use ($array): bool {
                if (!is_array($subject)) {
                    return false;
                }
                return array_all($array, fn($value, $key) => array_key_exists($key, $subject) && (new IsEqual($value))->matches($subject[$key]));
            },
            'matches the array ' . Exporter::export($array),
            static fn(mixed $subject): string => self::matchFailure($subject, $array, 'an array has a key', 'Failed asserting that an array matches the array ' . Exporter::export($array) . '.'),
        ), message: $message);
    }

    // ── Objects ──────────────────────────────────────────────────

    /**
     * @param non-empty-string $property
     */
    public function toHaveProperty(string $property, mixed $value = Absent::Value, string $message = ''): self
    {
        if ($value !== Absent::Value) {
            return $this->assert(new Callback(
                static fn(mixed $subject): bool => is_object($subject)
                    && property_exists($subject, $property)
                    && (new IsEqual($value))->matches($subject->{$property}),
                sprintf("has the property '%s' with the expected value", $property),
            ), message: $message);
        }

        return $this->assert(new ObjectHasProperty($property), message: $message);
    }

    /**
     * A list of property names, or name => value pairs.
     *
     * @param array<array-key, mixed> $properties
     */
    public function toHaveProperties(array $properties, string $message = ''): self
    {
        if ($this->negated) {
            return $this->assertNegatedCompound(
                function () use ($properties): void {
                    foreach ($properties as $key => $value) {
                        if (is_int($key) && is_string($value) && $value !== '') {
                            $this->toHaveProperty($value);

                            continue;
                        }

                        $name = (string) $key;

                        if ($name === '') {
                            Assert::fail('toHaveProperties() received an empty property name.');
                        }

                        $this->toHaveProperty($name, $value);
                    }
                },
                'has all of ' . Exporter::export(array_values($properties)),
            );
        }

        foreach ($properties as $key => $value) {
            if (is_int($key) && is_string($value) && $value !== '') {
                $this->toHaveProperty($value, message: $message);

                continue;
            }

            $name = (string) $key;

            if ($name === '') {
                Assert::fail('toHaveProperties() received an empty property name.');
            }

            $this->toHaveProperty($name, $value, $message);
        }

        return $this;
    }

    /**
     * Every key => value pair of the subset, against object properties.
     *
     * @param array<array-key, mixed> $object
     */
    public function toMatchObject(array $object, string $message = ''): self
    {
        return $this->assert(new Callback(
            static function (mixed $subject) use ($object): bool {
                if (!is_object($subject)) {
                    return false;
                }
                return array_all($object, fn($value, $property) => property_exists($subject, (string) $property) && (new IsEqual($value))->matches($subject->{$property}));
            },
            'matches the object ' . Exporter::export($object),
            static fn(mixed $subject): string => self::matchFailure(is_object($subject) ? get_object_vars($subject) : $subject, $object, 'an object has a property', 'Failed asserting that an object matches the object ' . Exporter::export($object) . '.'),
        ), message: $message);
    }

    // ── Exceptions ───────────────────────────────────────────────

    /**
     * The value must be a closure; it is invoked here.
     *
     * The expectation is a class name or a message fragment; a closure
     * whose one parameter's type names the class, called with the
     * exception once it matches; or an exception, whose class and exact
     * message the thrown one must have. Negated, it passes exactly when
     * the positive form would fail, as under Pest.
     *
     * @param Closure|class-string<Throwable>|non-empty-string|Throwable $exception
     */
    public function toThrow(Closure|string|Throwable $exception, ?string $exceptionMessage = null, string $message = ''): self
    {
        if ($message === '') {
            $message = $this->message;
        }

        if (!$this->value instanceof Closure) {
            Assert::fail('toThrow() expects the expectation value to be a closure.');
        }

        $inspect = null;

        if ($exception instanceof Closure) {
            $inspect   = $exception;
            $exception = $this->exceptionTypeOf($exception);
        }

        try {
            ($this->value)();
        } catch (Throwable $thrown) {
            if ($this->negated) {
                if ($this->matchesThrown($thrown, $exception, $exceptionMessage)) {
                    Assert::fail($this->opposite($this->value));
                }

                Assert::assertThat(true, new IsTrue()); // counted: the mismatch was verified

                return $this;
            }

            $this->assertThrown($thrown, $exception, $exceptionMessage, $message);

            if ($inspect instanceof Closure) {
                $inspect($thrown);
            }

            return $this;
        }

        if ($this->negated) {
            Assert::assertThat(null, new IsNull()); // counted: the absence was verified

            return $this;
        }

        // ✓ Pest 5.3.3's words, after the test's own message as Pest 5.4.0 puts it.
        $failure = 'Exception [' . ($exception instanceof Throwable ? $exception::class : $exception) . '] not thrown.';

        Assert::fail($message === '' ? $failure : $message . "\n" . $failure);
    }

    /**
     * The class a toThrow() closure names through its one parameter's type.
     */
    private function exceptionTypeOf(Closure $closure): string
    {
        $parameters = (new ReflectionFunction($closure))->getParameters();
        $type       = count($parameters) === 1 ? $parameters[0]->getType() : null;

        if (!$type instanceof ReflectionNamedType) {
            throw new InvalidArgumentException('toThrow() takes a closure with one parameter whose type names the exception, as in function (InvalidArgumentException $e).');
        }

        return $type->getName();
    }

    /**
     * A class, or an interface unless the run reproduces Pest reading one
     * as a message fragment.
     *
     * @phpstan-assert-if-true class-string $exception
     */
    private function namesAType(string $exception): bool
    {
        return class_exists($exception)
            || (interface_exists($exception) && !in_array(Quirk::ThrowInterfaceAsMessage, self::$quirks, true));
    }

    private function matchesThrown(Throwable $thrown, string|Throwable $exception, ?string $exceptionMessage): bool
    {
        if ($exception instanceof Throwable) {
            return $thrown instanceof $exception && $thrown->getMessage() === ($exceptionMessage ?? $exception->getMessage());
        }

        if ($this->namesAType($exception)) {
            return $thrown instanceof $exception && ($exceptionMessage === null || str_contains($thrown->getMessage(), $exceptionMessage));
        }

        return str_contains($thrown->getMessage(), $exceptionMessage ?? $exception);
    }

    /**
     * The snapshot matcher (D-042) — the engine's one snapshot
     * assertion, reached from this dialect. Negation is meaningless
     * for a recording assertion and refuses loudly.
     *
     * @param ?non-empty-string $name
     */
    public function toMatchSnapshot(?string $name = null): self
    {
        if ($this->negated) {
            Assert::fail('->not->toMatchSnapshot() has no meaning: a snapshot records, it does not enumerate what a value is not.');
        }

        Snapshots::match($this->value, $name);

        return $this;
    }

    /**
     * The inline snapshot matcher (D-076): the expected value lives in
     * this call's argument, not a `.snap` file. `--update-snapshots`
     * rewrites the source to record it; once recorded, the exported
     * value must equal it. Negation is as meaningless here as for the
     * file flavor. The call site is captured here, from the caller.
     */
    public function toMatchInlineSnapshot(?string $expected = null): self
    {
        if ($this->negated) {
            Assert::fail('->not->toMatchInlineSnapshot() has no meaning: a snapshot records, it does not enumerate what a value is not.');
        }

        $frame = array_first(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1));

        Snapshots::matchInline($this->value, $expected, is_string($frame['file'] ?? null) ? $frame['file'] : '', is_int($frame['line'] ?? null) ? $frame['line'] : 0);

        return $this;
    }

    private function assertThrown(Throwable $thrown, string|Throwable $exception, ?string $exceptionMessage, string $message): void
    {
        if ($exception instanceof Throwable) {
            Assert::assertInstanceOf($exception::class, $thrown, $message);
            Assert::assertSame($exceptionMessage ?? $exception->getMessage(), $thrown->getMessage(), $message);

            return;
        }

        if ($this->namesAType($exception)) {
            Assert::assertInstanceOf($exception, $thrown, $message);
        } else {
            // A bare string is a message fragment, per the spec.
            $exceptionMessage ??= $exception;
        }

        if ($exceptionMessage !== null && !str_contains($thrown->getMessage(), $exceptionMessage)) {
            $failure = 'The exception message "' . $thrown->getMessage() . '" does not contain "' . $exceptionMessage . '".';

            Assert::fail($message === '' ? $failure : $message . "\n" . $failure);
        }

        Assert::assertThat(true, new IsTrue()); // count the successful expectation
    }

    // ── Internals ────────────────────────────────────────────────

    /**
     * The backing type of an enum, or null when the name is not an enum
     * or the enum is pure. Reflection is the only thing that knows —
     * `enum_exists()` cannot tell a pure enum from a backed one.
     */
    /**
     * @param list<Quirk> $quirks
     */
    public static function configure(array $quirks): void
    {
        self::$quirks = $quirks;
    }

    private static function enumBackedBy(string $enum): ?string
    {
        if (!enum_exists($enum)) {
            return null;
        }

        $backing = (new ReflectionEnum($enum))->getBackingType();

        return $backing instanceof ReflectionNamedType ? $backing->getName() : null;
    }

    /**
     * ✓ Pest 5.3.3 reports the first key whose value differs, and the
     * comparison under it: `an array has a key 'a' with the value 1.`
     *
     * @param array<array-key, mixed> $expected
     */
    private static function matchFailure(mixed $subject, array $expected, string $phrase, string $otherwise): string
    {
        if (!is_array($subject)) {
            return $otherwise;
        }

        foreach ($expected as $key => $value) {
            if (!array_key_exists($key, $subject)) {
                return $otherwise;
            }

            try {
                (new IsEqual($value))->evaluate($subject[$key]);
            } catch (AssertionFailedError $failure) {
                return sprintf("Failed asserting that %s %s with the value %s.\n%s", $phrase, PhpUnitExporter::export($key), PhpUnitExporter::export($subject[$key]), $failure->getMessage());
            }
        }

        return $otherwise;
    }

    /**
     * The failure of a negated matcher whose positive form held, as Pest
     * 5.3.3 writes it: the value shortened, the matcher's name in words,
     * each argument exported whole, `Expecting […] not to have key 'a'.`
     * $called names the matcher when it is not a `to…` frame of this
     * object: a custom matcher runs through __call.
     *
     * @param ?array{string, list<mixed>} $called
     */
    private function opposite(mixed $subject, ?array $called = null): string
    {
        [$matcher, $arguments] = $called ?? $this->calledMatcher();

        return sprintf(
            'Expecting %s not %s %s.',
            $this->pestValue($subject),
            strtolower((string) preg_replace('/(?<!^)[A-Z]/', ' $0', $matcher)),
            implode(' ', array_map(PhpUnitExporter::export(...), $arguments)),
        );
    }

    /**
     * The matcher the test called on this expectation: the outermost
     * `to…` frame of this object, so a matcher built on another reads as
     * the one written.
     *
     * @return array{string, list<mixed>}
     */
    private function calledMatcher(): array
    {
        $called = ['', []];

        foreach (debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT) as $frame) {
            if (($frame['object'] ?? null) === $this && str_starts_with($frame['function'], 'to')) {
                $called = [$frame['function'], $frame['args'] ?? []];
            }
        }

        return $called;
    }

    /** ✓ How Pest 5.3.3 shortens the value of a negation: `'ab…cd'`, `[…]`, `stdClass`, `Closure Object ()`. */
    private function pestValue(mixed $value): string
    {
        if (is_string($value)) {
            $exported = "'" . str_replace("\n", '', $value) . "'";

            return mb_strlen($exported) > 40 ? mb_substr($exported, 0, 30) . "\u{2026}" . mb_substr($exported, -7) : $exported;
        }

        if (is_array($value)) {
            return $value === [] ? '[]' : "[\u{2026}]";
        }

        if (is_object($value) && !$value instanceof UnitEnum) {
            return get_mangled_object_vars($value) === [] ? $value::class . ' Object ()' : $value::class;
        }

        return PhpUnitExporter::export($value);
    }

    /**
     * $requires is the subject type the matcher declines to work
     * without — see refuse(). It is checked here rather than in the
     * matcher so the refusal happens before LogicalNot is applied, and
     * so ->each refuses per item without walking the value twice.
     */
    private function assert(Constraint $constraint, ?SubjectRule $requires = null, string $message = ''): self
    {
        $applied = $this->negated ? new LogicalNot($constraint) : $constraint;

        foreach ($this->subjects() as $subject) {
            $this->refuse($subject, $requires);

            try {
                Assert::assertThat($subject, $applied, $message !== '' ? $message : $this->message);
            } catch (AssertionFailedError $failure) {
                // ✓ Pest 5.3.3 words a negation itself: `Expecting 'a' not to be 'a'.`
                throw $this->negated ? new AssertionFailedError($this->opposite($subject)) : $failure;
            }
        }

        $this->negated     = false;
        $this->shouldReset = true;

        return $this;
    }

    /**
     * The wrong-typed-subject refusal: eleven matchers in the spec
     * require a string or an iterable and decline anything else instead
     * of answering about it.
     *
     * Answering `false` instead reported GREEN where the incumbent
     * reports red. Positive, the two are the same outcome; negated they
     * are opposites, because a failure inverts and a refusal does not —
     * `expect([])->not->toBeHostname()` errors in the incumbent and
     * passed here, so a migrated suite went green exactly where it had
     * been red. Measured in both forms over the whole corpus, which is
     * why the sweep now records a refusal as its own third state rather
     * than folding it into `f`.
     *
     * Applied per SUBJECT, not per call: measured,
     * `expect([[]])->each->toBeHostname()` refuses the item while
     * `expect(['localhost'])->each->toBeHostname()` passes, so the
     * container's own type is never what is asked about.
     *
     * SubjectRule carries the requirements and the wording for each,
     * measured one at a time against the running incumbent.
     */
    private function refuse(mixed $subject, ?SubjectRule $requires): void
    {
        if (!$requires instanceof SubjectRule || $requires->accepts($subject)) {
            return;
        }

        throw new InvalidExpectationValue($requires->refusal());
    }

    /**
     * What a matcher answers about: each item under `->each`, else the
     * value itself.
     *
     * @return array<array-key, mixed>
     */
    private function subjects(): array
    {
        return $this->spread ? $this->items('each') : [$this->value];
    }

    /**
     * assert() applies negation to exactly one constraint, then
     * consumes the flag — correct for a matcher with one assert()
     * call, wrong for one that loops over several (toContain(),
     * toContainEqual(), toHaveProperties()): only the loop's first
     * iteration would see $negated still true. Real Pest sidesteps
     * this because negation there lives entirely in a separate
     * wrapper object (OppositeExpectation), never a flag threaded
     * through the positive method itself — its generic fallback
     * (OppositeExpectation::__call, used by every matcher without a
     * bespoke override, which includes all three above) just runs the
     * whole positive call and inverts whether it threw. That gives a
     * weaker negation than "none of these" — "not *all* of these" —
     * confirmed against real Pest's own source, since toContain() has
     * no override there. $positive must run with $this->negated
     * already false (cleared below) so its own internal assert()
     * calls behave exactly as the un-negated method would.
     */
    private function assertNegatedCompound(Closure $positive, string $summary): self
    {
        $this->negated = false;

        try {
            $positive();
            $allSatisfied = true;
        } catch (AssertionFailedError) {
            $allSatisfied = false;
        }

        if ($allSatisfied) {
            Assert::fail($this->opposite($this->value));
        }

        return $this->assert(new Callback(static fn(): bool => true, $summary));
    }

    /**
     * The stricter sibling of assertNegatedCompound(): every item
     * must be individually absent, failing on the first one found —
     * matching real Pest's own toHaveKeys() override in
     * OppositeExpectation (unlike toContain() etc., which have no
     * override and so get the weaker generic fallback above).
     * $describeAndCheck must run with $this->negated already false
     * (cleared below), for the same reason as
     * assertNegatedCompound() — it returns [the name to report on
     * failure, a callable performing the positive-mode check for that
     * item], since toHaveKeys()'s int-indexed shorthand rows (a bare
     * key name, not key => value) mean $key itself is often just the
     * array's own position, not the thing being checked.
     *
     * @param array<array-key, mixed> $items
     * @param Closure(array-key, mixed): array{0: mixed, 1: Closure(): mixed} $describeAndCheck
     */
    private function assertNoneFound(array $items, Closure $describeAndCheck): self
    {
        $this->negated = false;

        foreach ($items as $key => $value) {
            [$name, $check] = $describeAndCheck($key, $value);

            try {
                $check();
            } catch (AssertionFailedError) {
                continue;
            }

            Assert::fail(sprintf('Expecting %s not to have key %s.', $this->pestValue($this->value), PhpUnitExporter::export($name)));
        }

        Assert::countSatisfiedAssertion();

        return $this;
    }

    /**
     * The value as key-preserving items, for each()/sequence().
     *
     * @return array<array-key, mixed>
     */
    private function items(string $modifier): array
    {
        if (!is_iterable($this->value)) {
            Assert::fail($modifier . ' expects the expectation value to be iterable.');
        }

        return is_array($this->value) ? $this->value : iterator_to_array($this->value);
    }

    /** A fresh expectation on the same value, negating the next matcher. */
    private function negate(): self
    {
        $negated              = new self($this->value, $this->message);
        $negated->negated     = true;
        $negated->spread      = $this->spread;
        $negated->root        = $this->root;
        $negated->shouldReset = $this->shouldReset;

        return $negated;
    }

    /** Higher-order member access: object property, or array key. */
    /**
     * A missing property or key is null, not a failure — real Pest's
     * own retrieve() is `$value->$key ?? $default`, the same silent
     * fallback (confirmed against Pest's Retrievable trait). A real
     * spatie/laravel-data test relies on exactly this: it chains
     * ->dataCollectionClass (the real property, on DataPropertyType,
     * is spelled dataCollectABLEClass — the test has had this typo
     * for a while) ->toBeNull(), which only ever passed because the
     * missing-property fallback IS null.
     */
    private function member(mixed $subject, string $name): mixed
    {
        // property_exists() is true for a declared-but-uninitialized
        // typed property, but reading it directly still fatals
        // ("must not be accessed before initialization") — real Pest's
        // own retrieve() is $value->$key ?? $default specifically to
        // stay safe there: ?? uses isset() semantics, which treats an
        // uninitialized typed property as unset instead of fataling
        // (confirmed against a real spatie/laravel-data case: a
        // property left uninitialized by disabled name-mapping).
        if (is_object($subject) && property_exists($subject, $name)) {
            return $subject->{$name} ?? null;
        }

        if (is_array($subject) && array_key_exists($name, $subject)) {
            return $subject[$name];
        }

        // A property served through __get: property_exists() is false for
        // it, so it read as null. `??` asks __isset and then __get, as
        // Pest 5.4.0's retrieve() does: `expect($response)->headers`.
        $served = is_object($subject) ? $subject->{$name} ?? null : null;

        if ($served !== null) {
            return $served;
        }

        if ($subject instanceof ArrayAccess && $subject->offsetExists($name)) {
            return $subject[$name];
        }

        return null;
    }

    /**
     * @param key-of<self::CASE_PATTERNS> $style
     */
    private function caseConstraint(string $style): Callback
    {
        return new Callback(
            static function (mixed $value) use ($style): bool {
                $subject = self::stringify($value);

                return $subject !== null && preg_match(self::CASE_PATTERNS[$style], $subject) === 1;
            },
            'is ' . $style,
        );
    }

    /**
     * Reduce the subject, then let an EXISTING constraint decide.
     *
     * This is how the incumbent builds this family, and the difference is
     * not stylistic. A matcher that spells its own predicate out by hand
     * is an independent chance to disagree, and each disagreement then has
     * to be argued into "who is right" -- which is where quirks come from.
     * A matcher composed from a primitive inherits that primitive's
     * answers, so the verdict is settled by the same rule both engines
     * already share.
     *
     * The description stays ours. Fidelity is owed at the level of the
     * ANSWER, so the verdict comes from the primitive while the failure
     * message keeps naming the subject and the predicate -- the incumbent
     * reports "Failed asserting that false is true" here, which is a
     * verdict Crucible matches and a message it need not copy.
     *
     * The stringify() step is the cast family's; for a matcher guarded
     * by SubjectRule::IsString the subject is already a string when the
     * constraint runs, so it is the identity there.
     *
     * @param callable(string): mixed $reduce
     */
    private function reduced(callable $reduce, Constraint $inner, string $description): Callback
    {
        return new Callback(
            static function (mixed $value) use ($reduce, $inner): bool {
                $subject = self::stringify($value);

                return $subject !== null && $inner->evaluate($reduce($subject), '', true) === true;
            },
            $description,
        );
    }

    /**
     * The subject as the matcher should see it: the string itself, or
     * null for anything that is not one. toContain() reads its needle
     * through it too, when the subject is a string: measured, the
     * incumbent finds `1`, `true` and `null` in `'a1'`.
     *
     * Under Quirk::StringifiedSubject it is instead what PHP's cast
     * makes of the value, which is how `[]` reaches `toBeAlpha()` as
     * `'Array'` in the incumbent. The array case is spelled out rather
     * than cast, because casting one emits a warning that would surface
     * as a test failure rather than the verdict being reproduced.
     */
    private static function stringify(mixed $value): ?string
    {
        if (is_string($value)) {
            return $value;
        }

        // A rendering PHP itself endorses, so reading the subject
        // through it is a cast Crucible was missing, not a bug to gate.
        if (is_int($value) || is_float($value) || $value instanceof Stringable) {
            return (string) $value;
        }

        return match (true) {
            is_array($value) => 'Array',
            $value === null  => '',
            is_bool($value)  => $value ? '1' : '',
            // 'Resource id #N'. Measured: the incumbent casts one like
            // anything else, and toBeSlug() is where the answer differs
            // rather than merely coinciding -- it reduces to something
            // truthy, where every other matcher in the family rejects
            // the digits and the spaces either way.
            is_resource($value) => (string) $value,
            default             => null,
        };
    }

    /**
     * String keys at every depth must match the style; integer keys
     * are exempt (a list inside a payload is fine).
     *
     * Any iterable, not only an array. The incumbent's guard is on
     * `iterable` and it answers about what it admits: measured,
     * `expect(new ArrayObject(['camelCase' => 1]))->toHaveCamelCaseKeys()`
     * passes and the same object with a `'not-camel'` key fails.
     * Refusing either as a non-array would fail a suite the incumbent
     * passes, and no corpus value could have shown it — every one of
     * them is an array or a scalar.
     *
     * @param key-of<self::CASE_PATTERNS> $style
     */
    private function keyCaseConstraint(string $style): Callback
    {
        return new Callback(
            static function (mixed $value) use ($style): bool {
                if (!is_iterable($value)) {
                    return false;
                }

                return self::keysMatch(
                    is_array($value) ? $value : iterator_to_array($value),
                    self::CASE_PATTERNS[$style],
                );
            },
            'has ' . $style . ' keys',
        );
    }

    /**
     * @param array<array-key, mixed> $value
     * @param non-empty-string        $pattern
     */
    private static function keysMatch(array $value, string $pattern): bool
    {
        foreach ($value as $key => $item) {
            if (is_string($key) && preg_match($pattern, $key) !== 1) {
                return false;
            }

            if (is_array($item) && !self::keysMatch($item, $pattern)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Dot-notation traversal into nested arrays.
     *
     * @return array{bool, mixed} [found, value]
     */
    private static function dotGet(mixed $subject, string $key): array
    {
        $current = $subject;

        foreach (explode('.', $key) as $segment) {
            if (is_array($current) && array_key_exists($segment, $current)) {
                $current = $current[$segment];

                continue;
            }

            if ($current instanceof ArrayAccess && $current->offsetExists($segment)) {
                $current = $current[$segment];

                continue;
            }

            return [false, null];
        }

        return [true, $current];
    }
}
