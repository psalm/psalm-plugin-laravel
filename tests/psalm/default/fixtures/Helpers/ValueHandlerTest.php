<?php // value() returns an argument that is not a Closure unchanged

declare(strict_types=1);

namespace App\Sandbox\ValueHandler;

use Illuminate\Contracts\Support\Htmlable;

use function Psalm\Testing\assertType;

final class Invokable
{
    public function __invoke(): int
    {
        return 1;
    }
}

/**
 * @param list<string> $list
 * @param callable-string $callableString
 */
function value_returns_what_is_not_a_closure(
    string $string,
    ?string $nullable,
    array $list,
    Htmlable $interface,
    ?Invokable $invokable,
    string $callableString,
): void {
    assertType('string', value($string));
    assertType('string', value(value: $string));
    assertType('null|string', value($nullable));
    assertType('list<string>', value($list));
    assertType('\\Illuminate\\Contracts\\Support\\Htmlable', value($interface));
    assertType('\\App\\Sandbox\\ValueHandler\\Invokable|null', value($invokable));
    assertType('callable-string', value($callableString));
}

/**
 * @param string|(\Closure(): int) $union
 * @param (\Closure(): int)|null $nullable
 * @param (\Closure(): void)|string $void
 */
function value_calls_only_the_closure_of_a_union(string|\Closure $union, ?\Closure $nullable, string|\Closure $void): int
{
    assertType('int|string', value($union));
    assertType('null|string', value($void));

    return value($nullable) ?? 5;
}

/**
 * The closure may be behind each of these, so nothing is known about the result.
 *
 * @param string|(\Closure(): mixed) $mixedClosure
 * @param int|(\Closure<T>(T): T) $generic
 */
function value_of_a_possible_closure_is_mixed(
    \Closure $closure,
    string|\Closure|null $union,
    string|\Closure $mixedClosure,
    int|\Closure $generic,
    callable $callable,
    object $object,
    string ...$spread,
): void {
    assertType('mixed', value($closure));
    assertType('mixed', value($union));
    assertType('mixed', value($mixedClosure));
    assertType('mixed', value($generic, 'a'));
    assertType('mixed', value($callable));
    assertType('mixed', value($object));
    assertType('mixed', value(...$spread));
}

function value_of_a_lone_closure_is_its_result(): void
{
    assertType('bool', value(static fn(\stdClass $row): bool => isset($row->id), new \stdClass()));
    assertType('int<0, max>', value(\strlen(...), 'abc'));
}

/**
 * @template T
 * @param T|(\Closure(): T) $default
 * @return T
 */
function value_in_a_generic_wrapper(mixed $default): mixed
{
    return value($default);
}

/**
 * @template T of array<string, \Closure>
 * @template K of key-of<T>
 * @param T $array
 * @param K $key
 * @param value-of<T> $element
 */
function value_of_a_template_element_is_mixed(array $array, string $key, mixed $element): void
{
    assertType('mixed', value($array[$key]));
    assertType('mixed', value($element));
}

/** @psalm-ignore-nullable-return */
function maybe(): ?string
{
    return \random_int(0, 1) === 1 ? 'a' : null;
}

function value_keeps_ignored_null(): int
{
    return \strlen(value(maybe()));
}

/**
 * The handler sees direct calls only: the callable form keeps the possibly mixed result of the stub.
 *
 * @param string|(\Closure(): int) $union
 */
function value_as_a_callable(string|\Closure $union): void
{
    $value = value(...);
    assertType('int|mixed', $value($union));
}

function value_reads_the_parameter_named_value(): void
{
    assertType("'x'", value(VALUE: 1, value: 'x'));
}

/** Later calls still widen the type arguments of a `new` object, so the handler declines. */
function value_leaves_the_type_arguments_of_a_new_object_open(bool $lazy): void
{
    $object = new \ArrayObject([1]);
    $object[] = 'a';
    assertType('mixed', value($object));
    assertType('mixed', value(['items' => $object]));

    $made = value($lazy ? static fn() => new \ArrayObject(['a']) : new \ArrayObject(['a']));
    $made->append('b');
}

/** @param \Generator<int, string, never, void>|(\Closure(): int) $generator */
function value_keeps_a_never_type_argument(\Generator|\Closure $generator): void
{
    assertType('\\Generator<int, string, never, void>|int', value($generator));
}

function noop(): void {}

function value_of_a_void_call_is_mixed(): void
{
    assertType('mixed', value(noop()));
}

function &reference(): string
{
    $string = 'a';

    return $string;
}

function value_returns_no_reference(): void
{
    $_reference = &value(reference()); // error: UnsupportedReferenceUsage
}
