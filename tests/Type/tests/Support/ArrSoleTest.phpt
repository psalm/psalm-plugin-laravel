--SKIPIF--
<?php
require getcwd() . '/vendor/autoload.php';
\Tests\Psalm\LaravelPlugin\Type\LaravelVersion::skipBelow('12.4.0');
--FILE--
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
    /** @psalm-check-type-exact $_result = int */
}

/** @param list<string> $list */
function test_sole_types_untyped_bool_closure_params(array $list): void
{
    $_result = Arr::sole($list, static function ($value, $key): bool {
        $_value = $value;
        /** @psalm-check-type-exact $_value = mixed */
        $_key = $key;
        /** @psalm-check-type-exact $_key = array-key */

        return $value !== '' && $key > 0;
    });
    /** @psalm-check-type-exact $_result = string */
}

/** @param array<string, int> $array */
function test_sole_typed_one_param_closure_is_accepted(array $array): void
{
    $_result = Arr::sole($array, static fn (int $value): bool => $value > 0);
    /** @psalm-check-type-exact $_result = int */
}

/** @param array<string, int> $array */
function test_sole_null_callback(array $array): void
{
    $_result = Arr::sole($array, null);
    /** @psalm-check-type-exact $_result = int */
}
--EXPECTF--
