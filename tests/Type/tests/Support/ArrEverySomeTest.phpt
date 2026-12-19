--FILE--
<?php declare(strict_types=1);

use Illuminate\Support\Arr;

/**
 * Arr::every() and Arr::some() pass the value and the key to the callback, so an untyped closure
 * gets the input's value type and key type. Generators are covered in ArrEverySomeGeneratorTest.phpt
 * (Laravel 13.22.0+ only).
 */

/** @param array<string, int> $array */
function test_every_types_untyped_closure_params(array $array): bool
{
    return Arr::every($array, static function ($value, $key): bool {
        $_value = $value;
        /** @psalm-check-type-exact $_value = int */
        $_key = $key;
        /** @psalm-check-type-exact $_key = string */

        return $value > 0 && $key !== '';
    });
}

/** @param list<string> $list */
function test_some_types_untyped_closure_params(array $list): bool
{
    return Arr::some($list, static function ($value, $key): bool {
        $_value = $value;
        /** @psalm-check-type-exact $_value = string */
        $_key = $key;
        /** @psalm-check-type-exact $_key = int<0, max> */

        return $value !== '' && $key > 0;
    });
}

/** @param array<string, int> $array */
function test_every_named_arguments_and_bool_result(array $array): void
{
    $_result = Arr::every(callback: static function ($value): bool {
        $_value = $value;
        /** @psalm-check-type-exact $_value = int */

        return $value > 0;
    }, array: $array);
    /** @psalm-check-type-exact $_result = bool */
}

/** @param array<string, int> $array */
function test_every_callback_param_mismatch_is_reported(array $array): void
{
    Arr::every($array, static fn (string $value): bool => $value !== '');
}

--EXPECTF--
InvalidScalarArgument on line %d: Argument 2 of Illuminate\Support\Arr::every expects callable[impure](int, string):bool, but Closure[pure](string):bool provided
