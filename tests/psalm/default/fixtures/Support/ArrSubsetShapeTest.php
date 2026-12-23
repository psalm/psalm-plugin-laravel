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
                                                               
    $_name = Arr::except($data, 'age')['name']; \Psalm\Testing\assertType('array{name: string}', $_rest);
                                                   \Psalm\Testing\assertType('string', $_name);
}

/** @param array{age: int, name: string, email: string} $data */
function test_except_removes_listed_keys(array $data): void
{
    $_rest = Arr::except($data, ['age', 'email']);
                                                                \Psalm\Testing\assertType('array{name: string}', $_rest);
}

/** @param array{age: int, name: string} $data */
function test_except_named_arguments(array $data): void
{
    $_rest = Arr::except(keys: 'age', array: $data);
                                                                \Psalm\Testing\assertType('array{name: string}', $_rest);
}

/** @param array{age: int, name: string} $data */
function test_except_absent_key_is_a_no_op(array $data): void
{
    $_rest = Arr::except($data, 'missing');
                                                                          \Psalm\Testing\assertType('array{age: int, name: string}', $_rest);
}

/** @param array{age: int, name: string} $data */
function test_except_every_key_gives_empty_array(array $data): void
{
    $_rest = Arr::except($data, ['age', 'name']);
                                                                \Psalm\Testing\assertType('array<never, never>', $_rest);
}

/** @param array{1: string, name: int} $data */
function test_except_int_like_string_key_is_an_int_key(array $data): void
{
    $_rest = Arr::except($data, '1');
                                                             \Psalm\Testing\assertType('array{name: int}', $_rest);
}

/** @param array{string, string, string} $list */
function test_except_from_list_is_not_a_list(array $list): void
{
    $_rest = Arr::except($list, 1);
                                                                        \Psalm\Testing\assertType('array{0: string, 2: string}', $_rest);
}

/** @param array{a?: int, b: string} $data */
function test_except_keeps_optional_key(array $data): void
{
    $_rest = Arr::except($data, 'b');
                                                           \Psalm\Testing\assertType('array{a?: int}', $_rest);
}

/** @param array{age: int, name: string} $data */
function test_except_non_literal_keys_make_every_key_optional(array $data, string $key): void
{
    $_rest = Arr::except($data, $key);
                                                                            \Psalm\Testing\assertType('array{age?: int, name?: string}', $_rest);
}

/** @param array{age: int, name: string, email: string} $data */
function test_only_keeps_literal_key(array $data): void
{
    $_kept = Arr::only($data, 'name');
                                                                \Psalm\Testing\assertType('array{name: string}', $_kept);
}

/** @param array{age: int, name: string, email: string} $data */
function test_only_keeps_listed_keys_in_shape_order(array $data): void
{
    $_kept = Arr::only($data, ['email', 'name']);
                                                                               \Psalm\Testing\assertType('array{name: string, email: string}', $_kept);
}

/** @param array{age: int, name: string, email: string} $data */
function test_only_absent_keys_are_ignored(array $data): void
{
    $_kept = Arr::only($data, ['name', 'missing']);
                                                                \Psalm\Testing\assertType('array{name: string}', $_kept);
}

/** @param array{age: int, name: string} $data */
function test_only_no_matching_key_gives_empty_array(array $data): void
{
    $_kept = Arr::only($data, 'missing');
                                                                \Psalm\Testing\assertType('array<never, never>', $_kept);
}

/** @param array{a?: int, b: string} $data */
function test_only_keeps_optional_key_optional(array $data): void
{
    $_kept = Arr::only($data, 'a');
                                                           \Psalm\Testing\assertType('array{a?: int}', $_kept);
}

/** @param array{string, string} $list */
function test_only_all_keys_of_a_list_stays_a_list(array $list): void
{
    $_kept = Arr::only($list, [0, 1]);
                                                                  \Psalm\Testing\assertType('array{string, string}', $_kept);
}

/** @param array{string, string, string} $list */
function test_only_subset_of_a_list_is_not_a_list(array $list): void
{
    $_kept = Arr::only($list, ['2', 0]);
                                                                        \Psalm\Testing\assertType('array{0: string, 2: string}', $_kept);
}

/** @param array{age: int, name: string} $data */
function test_only_non_literal_keys_make_every_key_optional(array $data, array $keys): void
{
    $_kept = Arr::only($data, $keys);
                                                                            \Psalm\Testing\assertType('array{age?: int, name?: string}', $_kept);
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
                                                                           \Psalm\Testing\assertType('array<string, bool|int|string>', $_rest);
}

/** @param array{a: int}|array{b: string} $data */
function test_union_of_shapes_declines(array $data): void
{
    $_rest = Arr::only($data, 'a');
                                                                       \Psalm\Testing\assertType('array<\'a\'|\'b\', int|string>', $_rest);
}

/** @param array{a: int, b: string} $data */
function test_except_dotted_key_declines(array $data): void
{
    $_rest = Arr::except($data, 'a.b');
                                                                       \Psalm\Testing\assertType('array<\'a\'|\'b\', int|string>', $_rest);
}

/** @param array{a: int, b: string} $data */
function test_only_dotted_key_is_a_plain_key(array $data): void
{
    $_kept = Arr::only($data, 'a.b');
                                                                \Psalm\Testing\assertType('array<never, never>', $_kept);
}

/** @param array{a: int, b: string} $data */
function test_float_key_declines(array $data): void
{
    $_rest = Arr::except($data, 1.5);
                                                                       \Psalm\Testing\assertType('array<\'a\'|\'b\', int|string>', $_rest);
}

/**
 * @param array{a: int, b: string} $data
 * @param array{array{a: int, b: string}, string} $args
 */
function test_unpacked_arguments_decline(array $data, array $args): void
{
    $_rest = Arr::except(...$args);
                                                                       \Psalm\Testing\assertType('array<\'a\'|\'b\', int|string>', $_rest);
}

/** @param array<string, int> $data */
function test_generic_array_keeps_the_stub_answer(array $data): void
{
    $_rest = Arr::except($data, 'a');
                                                               \Psalm\Testing\assertType('array<string, int>', $_rest);
}

/** @param array{'a.b': int, name: string} $data */
function test_except_present_dotted_key_declines(array $data): void
{
    $_rest = Arr::except($data, 'a.b');
                                                                            \Psalm\Testing\assertType('array<\'a.b\'|\'name\', int|string>', $_rest);
}

/** @param array{'a.b'?: int, name: string} $data */
function test_except_optional_dotted_key_declines(array $data): void
{
    $_rest = Arr::except($data, 'a.b');
                                                                            \Psalm\Testing\assertType('array<\'a.b\'|\'name\', int|string>', $_rest);
}

/** @param array{'a.b': int, drop: string} $data */
function test_except_repeated_dotted_key_declines(array $data): void
{
    $_rest = Arr::except($data, ['a.b', 'a.b', 'drop']);
                                                                            \Psalm\Testing\assertType('array<\'a.b\'|\'drop\', int|string>', $_rest);
}

/** @param array{a: array{b: int}, c: int} $data */
function test_except_string_keys_decline_when_a_value_may_be_an_array(array $data, string $key): void
{
    $_rest = Arr::except($data, $key);
                                                                              \Psalm\Testing\assertType('array<\'a\'|\'c\', array{b: int}|int>', $_rest);
}

/** @param array{a: array{b: int}, c: int} $data */
function test_except_string_keys_array_decline_when_a_value_may_be_an_array(array $data, array $keys): void
{
    /** @var list<non-empty-string> $keys */
    $_rest = Arr::except($data, $keys);
                                                                              \Psalm\Testing\assertType('array<\'a\'|\'c\', array{b: int}|int>', $_rest);
}

/** @param array{a: int, b: string|null} $data */
function test_except_string_keys_keep_the_shape_when_values_are_scalars(array $data, string $key): void
{
    $_rest = Arr::except($data, $key);
                                                                            \Psalm\Testing\assertType('array{a?: int, b?: null|string}', $_rest);
}

/** @param array{a: array{b: int}, c: int} $data */
function test_except_keys_without_a_dot_keep_the_shape_with_array_values(array $data, int $key): void
{
    $_rest = Arr::except($data, $key);
                                                                              \Psalm\Testing\assertType('array{a?: array{b: int}, c?: int}', $_rest);
}

/**
 * @param array{a: array{b: int}, c: int} $data
 * @param 'a'|'c' $key
 */
function test_except_literal_union_without_a_dot_keeps_the_shape(array $data, string $key): void
{
    $_rest = Arr::except($data, $key);
                                                                              \Psalm\Testing\assertType('array{a?: array{b: int}, c?: int}', $_rest);
}

/** @param array{a: array{b: int}, c: int} $data */
function test_only_string_keys_keep_the_shape_with_array_values(array $data, string $key): void
{
    $_kept = Arr::only($data, $key);
                                                                              \Psalm\Testing\assertType('array{a?: array{b: int}, c?: int}', $_kept);
}

/** @param array{string, string, string} $list */
function test_only_int_key(array $list): void
{
    $_kept = Arr::only($list, 0);
                                                          \Psalm\Testing\assertType('array{string}', $_kept);
}

/** @param array{age: int, name: string} $data */
function test_empty_key_list(array $data): void
{
    $_kept = Arr::only($data, []);
                                                               
    $_rest = Arr::except($data, []); \Psalm\Testing\assertType('array<never, never>', $_kept);
                                                                          \Psalm\Testing\assertType('array{age: int, name: string}', $_rest);
}

/** @param array{string, string, string} $list */
function test_only_list_prefix_stays_a_list(array $list): void
{
    $_kept = Arr::only($list, [0, 1]);
                                                                 \Psalm\Testing\assertType('list{string, string}', $_kept);
}

/** @param array{string, string, string} $list */
function test_except_list_tail_stays_a_list(array $list): void
{
    $_rest = Arr::except($list, 2);
                                                                 \Psalm\Testing\assertType('list{string, string}', $_rest);
}

/** @param array{string, string, string} $list */
function test_only_list_gap_is_not_a_list(array $list): void
{
    $_kept = Arr::only($list, [0, 2]);
                                                                        \Psalm\Testing\assertType('array{0: string, 2: string}', $_kept);
}

final class ArrSubsetShapeSubclass extends Arr {}

/** @param array{age: int, name: string} $data */
function test_subclass_call_declines(array $data): void
{
    $_rest = ArrSubsetShapeSubclass::except($data, 'age');
                                                                            \Psalm\Testing\assertType('array<\'age\'|\'name\', int|string>', $_rest);
}

final class ArrSubsetShapeChild extends Arr
{
    /** @param array{age: int, name: string} $data */
    public static function viaParent(array $data): void
    {
        $_rest = parent::except($data, 'age');
                                                                                \Psalm\Testing\assertType('array<\'age\'|\'name\', int|string>', $_rest);
    }
}

/**
 * @param array{age: int, name: string} $data
 * @param class-string<Arr> $class
 */
function test_class_string_call_declines(array $data, string $class): void
{
    $_rest = $class::except($data, 'age');
                                                                            \Psalm\Testing\assertType('array<\'age\'|\'name\', int|string>', $_rest);
}

/** @param array{age: int, name: string} $data */
function test_instance_call_declines(array $data, Arr $arr): void
{
    $_rest = $arr->except($data, 'age');
                                                                            \Psalm\Testing\assertType('array<\'age\'|\'name\', int|string>', $_rest);
}
