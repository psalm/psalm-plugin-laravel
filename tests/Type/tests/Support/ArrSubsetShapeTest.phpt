--FILE--
<?php declare(strict_types=1);

use Illuminate\Support\Arr;

/**
 * Arr::except() and Arr::only() keep a sealed array SHAPE when the keys are literals, so the common
 * `Arr::except($request->validate([...]), 'key')['other']` idiom keeps its precise value types.
 * Non-literal keys keep the shape with every key optional.
 */

/** @param array{age: int, name: string} $data */
function test_except_removes_literal_key(array $data): void
{
    $_rest = Arr::except($data, 'age');
    /** @psalm-check-type-exact $_rest = array{name: string} */
    $_name = Arr::except($data, 'age')['name'];
    /** @psalm-check-type-exact $_name = string */
}

/** @param array{age: int, name: string, email: string} $data */
function test_except_removes_listed_keys(array $data): void
{
    $_rest = Arr::except($data, ['age', 'email']);
    /** @psalm-check-type-exact $_rest = array{name: string} */
}

/** @param array{age: int, name: string} $data */
function test_except_named_arguments(array $data): void
{
    $_rest = Arr::except(keys: 'age', array: $data);
    /** @psalm-check-type-exact $_rest = array{name: string} */
}

/** @param array{age: int, name: string} $data */
function test_except_absent_key_is_a_no_op(array $data): void
{
    $_rest = Arr::except($data, 'missing');
    /** @psalm-check-type-exact $_rest = array{age: int, name: string} */
}

/** @param array{age: int, name: string} $data */
function test_except_every_key_gives_empty_array(array $data): void
{
    $_rest = Arr::except($data, ['age', 'name']);
    /** @psalm-check-type-exact $_rest = array<never, never> */
}

/** @param array{1: string, name: int} $data */
function test_except_int_like_string_key_is_an_int_key(array $data): void
{
    $_rest = Arr::except($data, '1');
    /** @psalm-check-type-exact $_rest = array{name: int} */
}

/** @param array{string, string, string} $list */
function test_except_from_list_is_not_a_list(array $list): void
{
    $_rest = Arr::except($list, 1);
    /** @psalm-check-type-exact $_rest = array{0: string, 2: string} */
}

/** @param array{a?: int, b: string} $data */
function test_except_keeps_optional_key(array $data): void
{
    $_rest = Arr::except($data, 'b');
    /** @psalm-check-type-exact $_rest = array{a?: int} */
}

/** @param array{age: int, name: string} $data */
function test_except_non_literal_keys_make_every_key_optional(array $data, string $key): void
{
    $_rest = Arr::except($data, $key);
    /** @psalm-check-type-exact $_rest = array{age?: int, name?: string} */
}

/** @param array{age: int, name: string, email: string} $data */
function test_only_keeps_literal_key(array $data): void
{
    $_kept = Arr::only($data, 'name');
    /** @psalm-check-type-exact $_kept = array{name: string} */
}

/** @param array{age: int, name: string, email: string} $data */
function test_only_keeps_listed_keys_in_shape_order(array $data): void
{
    $_kept = Arr::only($data, ['email', 'name']);
    /** @psalm-check-type-exact $_kept = array{name: string, email: string} */
}

/** @param array{age: int, name: string, email: string} $data */
function test_only_absent_keys_are_ignored(array $data): void
{
    $_kept = Arr::only($data, ['name', 'missing']);
    /** @psalm-check-type-exact $_kept = array{name: string} */
}

/** @param array{age: int, name: string} $data */
function test_only_no_matching_key_gives_empty_array(array $data): void
{
    $_kept = Arr::only($data, 'missing');
    /** @psalm-check-type-exact $_kept = array<never, never> */
}

/** @param array{a?: int, b: string} $data */
function test_only_keeps_optional_key_optional(array $data): void
{
    $_kept = Arr::only($data, 'a');
    /** @psalm-check-type-exact $_kept = array{a?: int} */
}

/** @param array{string, string} $list */
function test_only_all_keys_of_a_list_stays_a_list(array $list): void
{
    $_kept = Arr::only($list, [0, 1]);
    /** @psalm-check-type-exact $_kept = array{string, string} */
}

/** @param array{string, string, string} $list */
function test_only_subset_of_a_list_is_not_a_list(array $list): void
{
    $_kept = Arr::only($list, ['2', 0]);
    /** @psalm-check-type-exact $_kept = array{0: string, 2: string} */
}

/** @param array{age: int, name: string} $data */
function test_only_non_literal_keys_make_every_key_optional(array $data, array $keys): void
{
    $_kept = Arr::only($data, $keys);
    /** @psalm-check-type-exact $_kept = array{age?: int, name?: string} */
}

/**
 * @param array{name: string, email: string, age: int} $data
 * @return array{name: string, email: string}
 */
function test_only_satisfies_a_shape_return_type(array $data): array
{
    return Arr::only($data, ['name', 'email']);
}

// --- decline: the stub's generic answer stays ---

/** @param array{age: int, name: string, ...<string, bool>} $data */
function test_unsealed_shape_declines(array $data): void
{
    $_rest = Arr::except($data, 'age');
    /** @psalm-check-type-exact $_rest = array<string, bool|int|string> */
}

/** @param array{a: int}|array{b: string} $data */
function test_union_of_shapes_declines(array $data): void
{
    $_rest = Arr::only($data, 'a');
    /** @psalm-check-type-exact $_rest = array<'a'|'b', int|string> */
}

/** @param array{a: int, b: string} $data */
function test_except_dotted_key_declines(array $data): void
{
    $_rest = Arr::except($data, 'a.b');
    /** @psalm-check-type-exact $_rest = array<'a'|'b', int|string> */
}

/** @param array{a: int, b: string} $data */
function test_only_dotted_key_is_a_plain_key(array $data): void
{
    $_kept = Arr::only($data, 'a.b');
    /** @psalm-check-type-exact $_kept = array<never, never> */
}

/** @param array{a: int, b: string} $data */
function test_float_key_declines(array $data): void
{
    $_rest = Arr::except($data, 1.5);
    /** @psalm-check-type-exact $_rest = array<'a'|'b', int|string> */
}

/**
 * @param array{a: int, b: string} $data
 * @param array{array{a: int, b: string}, string} $args
 */
function test_unpacked_arguments_decline(array $data, array $args): void
{
    $_rest = Arr::except(...$args);
    /** @psalm-check-type-exact $_rest = array<'a'|'b', int|string> */
}

/** @param array<string, int> $data */
function test_generic_array_keeps_the_stub_answer(array $data): void
{
    $_rest = Arr::except($data, 'a');
    /** @psalm-check-type-exact $_rest = array<string, int> */
}

final class ArrSubsetShapeSubclass extends Arr {}

/** @param array{age: int, name: string} $data */
function test_subclass_call_declines(array $data): void
{
    $_rest = ArrSubsetShapeSubclass::except($data, 'age');
    /** @psalm-check-type-exact $_rest = array<'age'|'name', int|string> */
}
--EXPECTF--
