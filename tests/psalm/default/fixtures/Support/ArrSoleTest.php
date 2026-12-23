<?php declare(strict_types=1);

use Illuminate\Support\Arr;

/**
 * Arr::sole() returns the only element (matching the callback, when given), so the result is the input's value type
 * and the callback gets the value and the key typed from the input.
 */

/** @param array<string, int> $array */
function test_sole_returns_value_type(array $array): void
{
    $_result = Arr::sole($array);
                                                  \Psalm\Testing\assertType('int', $_result);
}

/** @param list<string> $list */
function test_sole_types_untyped_bool_closure_params(array $list): void
{
    $_result = Arr::sole($list, static function ($value, $key): bool {
        $_value = $value;
                                                       
        $_key = $key; \Psalm\Testing\assertType('string', $_value);
                                                           \Psalm\Testing\assertType('int<0, max>', $_key);

        return $value !== '' && $key > 0;
    });
                                                     \Psalm\Testing\assertType('string', $_result);
}

/** @param array<string, int> $array */
function test_sole_typed_one_param_closure_is_accepted(array $array): void
{
    $_result = Arr::sole($array, static fn (int $value): bool => $value > 0);
                                                  \Psalm\Testing\assertType('int', $_result);
}

/** @param array<string, int> $array */
function test_sole_null_callback_and_named_arguments(array $array): void
{
    $_result = Arr::sole(callback: null, array: $array);
                                                  \Psalm\Testing\assertType('int', $_result);
}
