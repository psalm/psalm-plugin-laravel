<?php declare(strict_types=1);

use Illuminate\Support\Arr;

/**
 * Arr::except(), Arr::only() and Arr::whereNotNull() return a subset of the input, so the key and value types survive.
 * A list input becomes `array<int<0, max>, T>`: removing or filtering elements leaves gaps, so the result is never a list.
 */

/** @param array<string, int> $array */
function test_except_keeps_key_and_value_types(array $array): void
{
    $_result = Arr::except($array, ['a', 'b']);
                                                                 \Psalm\Testing\assertType('array<string, int>', $_result);
}

/** @param list<string> $list */
function test_except_list_is_not_a_list(array $list): void
{
    $_result = Arr::except($list, 0);
                                                                         \Psalm\Testing\assertType('array<int<0, max>, string>', $_result);
}

/** @param array<string, int> $array */
function test_except_named_arguments(array $array): void
{
    $_result = Arr::except(keys: 'a', array: $array);
                                                                 \Psalm\Testing\assertType('array<string, int>', $_result);
}

/** @param array<string, int> $array */
function test_only_keeps_key_and_value_types(array $array): void
{
    $_result = Arr::only($array, ['a', 'b']);
                                                                 \Psalm\Testing\assertType('array<string, int>', $_result);
}

/** @param list<string> $list */
function test_only_list_is_not_a_list(array $list): void
{
    $_result = Arr::only($list, ['0', '1']);
                                                                         \Psalm\Testing\assertType('array<int<0, max>, string>', $_result);
}

/** @param array<string, int> $array */
function test_only_named_arguments(array $array): void
{
    $_result = Arr::only(keys: 'a', array: $array);
                                                                 \Psalm\Testing\assertType('array<string, int>', $_result);
}

/** @param array<string, int|null> $array */
function test_whereNotNull_drops_null_from_value_type(array $array): void
{
    $_result = Arr::whereNotNull($array);
                                                                 \Psalm\Testing\assertType('array<string, int>', $_result);
}

/** @param list<string|null> $list */
function test_whereNotNull_list_is_not_a_list(array $list): void
{
    $_result = Arr::whereNotNull($list);
                                                                         \Psalm\Testing\assertType('array<int<0, max>, string>', $_result);
}

/** @param array<string, int|null> $array */
function test_whereNotNull_named_argument(array $array): void
{
    $_result = Arr::whereNotNull(array: $array);
                                                                 \Psalm\Testing\assertType('array<string, int>', $_result);
}
