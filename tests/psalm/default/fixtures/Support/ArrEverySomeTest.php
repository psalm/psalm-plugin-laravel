<?php declare(strict_types=1);

use Illuminate\Support\Arr;
use function Psalm\Testing\assertType;

/**
 * Arr::every() and Arr::some() pass the value and the key to the callback, so an untyped closure
 * gets the input's value type and key type. Generators are covered in ArrEverySomeGeneratorTest.php
 * (Laravel 13.22.0+ only).
 */

/** @param array<string, int> $array */
function test_every_types_untyped_closure_params(array $array): bool
{
    return Arr::every($array, static function ($value, $key): bool {
        $_value = $value;
        $_key = $key;
        assertType('int', $_value);
        assertType('string', $_key);

        return $value > 0 && $key !== '';
    });
}

/** @param list<string> $list */
function test_some_types_untyped_closure_params(array $list): bool
{
    return Arr::some($list, static function ($value, $key): bool {
        $_value = $value;
        $_key = $key;
        assertType('string', $_value);
        assertType('int<0, max>', $_key);

        return $value !== '' && $key > 0;
    });
}

/** @param array<string, int> $array */
function test_every_named_arguments_and_bool_result(array $array): void
{
    $_result = Arr::every(callback: static function ($value): bool {
        $_value = $value;
        assertType('int', $_value);

        return $value > 0;
    }, array: $array);
    assertType('bool', $_result);
}

/** @param array<string, int> $array */
function test_every_callback_param_mismatch_is_reported(array $array): void
{
    Arr::every($array, static fn (string $value): bool => $value !== ''); // error: InvalidScalarArgument "Argument 2 of Illuminate\Support\Arr::every expects callable[impure](int, string):bool, but Closure[pure](string):bool provided"
}

